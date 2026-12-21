<?php

declare(strict_types=1);

/*
 * This file is part of the package jweiland/events2.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

namespace JWeiland\Events2\Tests\Functional\Importer;

use JWeiland\Events2\Configuration\ExtConf;
use JWeiland\Events2\Domain\Repository\CategoryRepository;
use JWeiland\Events2\Domain\Repository\EventRepository;
use JWeiland\Events2\Domain\Repository\LocationRepository;
use JWeiland\Events2\Domain\Repository\OrganizerRepository;
use JWeiland\Events2\Helper\PathSegmentHelper;
use JWeiland\Events2\Importer\EventRecordBuilder;
use JWeiland\Events2\Importer\XmlImporter;
use JWeiland\Events2\Tests\Functional\Events2Constants;
use JWeiland\Events2\Tests\Functional\Traits\ImportFileTrait;
use JWeiland\Events2\Utility\DateTimeUtility;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use TYPO3\CMS\Core\Database\Query\Restriction\HiddenRestriction;
use TYPO3\CMS\Core\EventDispatcher\EventDispatcher;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Extbase\Persistence\PersistenceManagerInterface;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Functional test for XmlImporter
 */
class XmlImporterTest extends FunctionalTestCase
{
    use ImportFileTrait;

    protected XmlImporter $subject;

    protected EventRepository $eventRepository;

    protected ExtConf $extConf;

    protected EventDispatcher|MockObject $eventDispatcherMock;

    protected PathSegmentHelper $pathSegmentHelper;

    protected array $coreExtensionsToLoad = [
        'form',
        'reactions',
    ];

    protected array $testExtensionsToLoad = [
        'jweiland/events2',
    ];

    protected array $configurationToUseInTestInstance = [
        'SYS' => [
            'phpTimeZone' => Events2Constants::PHP_TIMEZONE,
        ],
    ];

    /**
     * I have set the date of the import events to 2025. That should be enough for the next years ;-)
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Events2PageTree.csv');

        $connection = $this->getConnectionPool()->getConnectionForTable('tx_events2_domain_model_location');
        $connection->insert(
            'tx_events2_domain_model_location',
            [
                'uid' => 1,
                'pid' => Events2Constants::PAGE_STORAGE,
                'location' => 'Cinema',
                'street' => 'Cinema Street',
                'house_number' => '42',
                'zip' => '12345',
                'city' => 'Everywhere',
            ],
        );

        $connection = $this->getConnectionPool()->getConnectionForTable('tx_events2_domain_model_organizer');
        $connection->insert(
            'tx_events2_domain_model_organizer',
            [
                'uid' => 1,
                'pid' => Events2Constants::PAGE_STORAGE,
                'organizer' => 'GmbH',
            ],
        );
        $connection->insert(
            'tx_events2_domain_model_organizer',
            [
                'uid' => 2,
                'pid' => Events2Constants::PAGE_STORAGE,
                'organizer' => 'Co. KG',
            ],
        );

        $this->eventRepository = $this->get(EventRepository::class);

        $this->extConf = new ExtConf(
            organizerIsRequired: true,
            locationIsRequired: true,
        );
        $this->subject = $this->createSubject($this->extConf);
    }

    protected function tearDown(): void
    {
        unset(
            $GLOBALS['BE_USER'],
            $this->eventRepository,
            $this->extConf,
            $this->subject,
        );

        $this->removeImportMessages();

        parent::tearDown();
    }

    #[Test]
    public function importWillCreate3events(): void
    {
        $fileObject = $this->getImportFile('Success.xml');

        $this->subject->setFile($fileObject);
        $this->subject->setStoragePid(Events2Constants::PAGE_STORAGE);

        self::assertTrue($this->subject->import());
        self::assertMatchesRegularExpression(
            '/We have processed 3 events/',
            $this->getImportMessages(),
        );
    }

    #[Test]
    public function importPassesRelationsOfEventToPostModifiersOfTca(): void
    {
        $slugConfiguration = &$GLOBALS['TCA']['tx_events2_domain_model_event']['columns']['path_segment']['config'];
        $slugConfiguration['generatorOptions']['postModifiers'][] = static fn(array $parameters): string
            => $parameters['slug']
            . '-location-' . $parameters['record']['location']
            . '-organizers-' . str_replace(',', '-', $parameters['record']['organizers'])
            . '-categories-' . $parameters['record']['categories'];
        unset($slugConfiguration);
        $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);

        $fileObject = $this->getImportFile('Success.xml');
        $this->subject->setFile($fileObject);
        $this->subject->setStoragePid(Events2Constants::PAGE_STORAGE);

        self::assertTrue($this->subject->import());

        $queryBuilder = $this->getConnectionPool()->getQueryBuilderForTable('tx_events2_domain_model_event');
        $queryBuilder->getRestrictions()->removeByType(HiddenRestriction::class);
        self::assertSame(
            [
                'einfacher-termin-location-1-organizers-1-2-categories-2',
                'wiederkehrender-termin-location-1-organizers-1-categories-2',
                'durchgaengiger-termin-location-1-organizers-2-categories-2',
            ],
            $queryBuilder
                ->select('path_segment')
                ->from('tx_events2_domain_model_event')
                ->orderBy('uid', 'ASC')
                ->executeQuery()
                ->fetchFirstColumn(),
        );
    }

    #[Test]
    public function importEventWithMissingCategoryEntryWillResultInErrorInMessagesTxt(): void
    {
        $fileObject = $this->getImportFile('MissingCategoryEntryEvent.xml');

        $this->subject->setFile($fileObject);
        $this->subject->setStoragePid(Events2Constants::PAGE_STORAGE);

        self::assertFalse($this->subject->import());
        self::assertMatchesRegularExpression(
            '/Missing child element.*?Expected is.*?categories/',
            $this->getImportMessages(),
        );
    }

    #[Test]
    public function importEventWithNotExistingCategoryInDatabaseWillResultInErrorInMessagesTxt(): void
    {
        $fileObject = $this->getImportFile('NotExistingCategoriesEvent.xml');

        $this->extConf = new ExtConf(
            organizerIsRequired: false,
            locationIsRequired: false,
        );
        $this->subject = $this->createSubject($this->extConf);

        $this->subject->setFile($fileObject);
        $this->subject->setStoragePid(Events2Constants::PAGE_STORAGE);

        self::assertFalse($this->subject->import());
        self::assertMatchesRegularExpression(
            '/Given category "I\'m not in database" does not exist/',
            $this->getImportMessages(),
        );
    }

    #[Test]
    public function importEventWithNotExistingOrganizerInDatabaseWillResultInErrorInMessagesTxt(): void
    {
        $fileObject = $this->getImportFile('NotExistingOrganizerEvent.xml');

        $this->subject->setFile($fileObject);
        $this->subject->setStoragePid(Events2Constants::PAGE_STORAGE);

        self::assertFalse($this->subject->import());
        self::assertMatchesRegularExpression(
            '/Given organizer "AG" does not exist/',
            $this->getImportMessages(),
        );
    }

    #[Test]
    public function importEventWithNotExistingLocationInDatabaseWillResultInErrorInMessagesTxt(): void
    {
        $fileObject = $this->getImportFile('NotExistingLocationEvent.xml');

        $this->extConf = new ExtConf(
            organizerIsRequired: false,
            locationIsRequired: true,
        );
        $this->subject = $this->createSubject($this->extConf);

        $this->subject->setFile($fileObject);
        $this->subject->setStoragePid(Events2Constants::PAGE_STORAGE);

        self::assertFalse($this->subject->import());
        self::assertMatchesRegularExpression(
            '/Given location "Not existing" does not exist/',
            $this->getImportMessages(),
        );
    }

    #[Test]
    public function importWillAddMessageOnNonExistingRemoteImage(): void
    {
        // Add a simple event
        $fileObject = $this->getImportFile('SimpleEventWithInvalidImageUrl.xml');

        $this->extConf = new ExtConf(
            organizerIsRequired: false,
            locationIsRequired: false,
        );
        $this->subject = $this->createSubject($this->extConf);

        $this->subject->setFile($fileObject);
        $this->subject->setStoragePid(Events2Constants::PAGE_STORAGE);
        self::assertTrue($this->subject->import());

        $queryBuilder = $this->getConnectionPool()->getQueryBuilderForTable('tx_events2_domain_model_event');
        $queryBuilder->getRestrictions()->removeByType(HiddenRestriction::class);
        $events = $queryBuilder
            ->select('*')
            ->from('tx_events2_domain_model_event')
            ->executeQuery()
            ->fetchAllAssociative();

        self::assertCount(
            1,
            $events,
        );

        self::assertMatchesRegularExpression(
            '/Image could not be downloaded/',
            $this->getImportMessages(),
        );
    }

    #[Test]
    public function importCreatesImageInFolderOfTodayNextToImportFile(): void
    {
        $fileObject = $this->getImportFile('SimpleEventWithInvalidImageUrl.xml');
        $importFolder = $fileObject->getParentFolder();
        $folderOfToday = 'Images/' . date('Y/m/d');
        // Other tests of this class may have imported images into the folder of today before
        if ($importFolder->hasFolder($folderOfToday)) {
            $importFolder->getSubfolder($folderOfToday)->delete();
        }

        $this->subject = $this->createSubject(new ExtConf(
            organizerIsRequired: false,
            locationIsRequired: false,
        ));
        $this->subject->setFile($fileObject);
        $this->subject->setStoragePid(Events2Constants::PAGE_STORAGE);
        $this->subject->import();

        $imageFolders = $importFolder->getSubfolder($folderOfToday)->getSubfolders();

        self::assertCount(1, $imageFolders);
        self::assertTrue(reset($imageFolders)->hasFile('cfh8wgghcm75digh5ce7mogwh.png'));
    }

    #[Test]
    public function importWillModifyPreviouslyImportedEventByImportId(): void
    {
        // Add a simple event
        $fileObject = $this->getImportFile('SimpleEvent.xml');

        $this->extConf = new ExtConf(
            organizerIsRequired: false,
            locationIsRequired: false,
        );
        $this->subject = $this->createSubject($this->extConf);

        $this->subject->setFile($fileObject);
        $this->subject->setStoragePid(Events2Constants::PAGE_STORAGE);
        self::assertTrue($this->subject->import());

        // Override a simple event
        $fileObject = $this->getImportFile('ModifySimpleEvent.xml');

        $this->subject->setFile($fileObject);
        $this->subject->setStoragePid(Events2Constants::PAGE_STORAGE);

        self::assertTrue(
            $this->subject->import(),
        );

        // Test, if we still have exactly one event
        $queryBuilder = $this->getConnectionPool()->getQueryBuilderForTable('tx_events2_domain_model_event');
        $queryBuilder->getRestrictions()->removeByType(HiddenRestriction::class);
        $events = $queryBuilder
            ->select('*')
            ->from('tx_events2_domain_model_event')
            ->executeQuery()
            ->fetchAllAssociative();

        self::assertCount(
            1,
            $events,
        );

        // Test values of the event
        self::assertSame(
            'Bearbeiteter Termin',
            $events[0]['title'],
        );
        self::assertSame(
            1920668400, // Dienstag, 12. November 2030 00:00:00 GMT+01:00
            $events[0]['event_begin'],
        );
        // Like the DataHandler: the path segment of an existing event is kept
        self::assertSame(
            'einfacher-termin',
            $events[0]['path_segment'],
        );
    }

    #[Test]
    public function deleteSimpleEvent(): void
    {
        // Add 2 simple events
        $fileObject = $this->getImportFile('SimpleEvent.xml');

        $this->extConf = new ExtConf(
            organizerIsRequired: false,
            locationIsRequired: false,
        );
        $this->subject = $this->createSubject($this->extConf);

        $this->subject->setFile($fileObject);
        $this->subject->setStoragePid(Events2Constants::PAGE_STORAGE);
        $this->subject->import(); // Import event to be deleted
        $this->subject->import(); // delete one of the imported event

        // Delete one simple event
        $fileObject = $this->getImportFile('DeleteSimpleEvent.xml');
        $this->subject->setFile($fileObject);
        $this->subject->setStoragePid(Events2Constants::PAGE_STORAGE);
        self::assertTrue($this->subject->import());

        // Test, if we still have exactly one event
        $queryBuilder = $this->getConnectionPool()->getQueryBuilderForTable('tx_events2_domain_model_event');
        $queryBuilder->getRestrictions()->removeByType(HiddenRestriction::class);
        $numberOfEvents = $queryBuilder
            ->count('*')
            ->from('tx_events2_domain_model_event')
            ->executeQuery()
            ->fetchOne();

        self::assertSame(
            1,
            $numberOfEvents,
        );
    }

    private function createSubject(ExtConf $extConf): XmlImporter
    {
        return new XmlImporter(
            $this->get(EventRepository::class),
            $this->get(OrganizerRepository::class),
            $this->get(LocationRepository::class),
            $this->get(CategoryRepository::class),
            $this->get(PersistenceManagerInterface::class),
            $this->get(PathSegmentHelper::class),
            new DateTimeUtility(),
            $extConf,
            $this->get(EventRecordBuilder::class),
        );
    }
}
