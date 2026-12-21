<?php

declare(strict_types=1);

/*
 * This file is part of the package jweiland/events2.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

namespace JWeiland\Events2\Tests\Functional\Service;

use JWeiland\Events2\Domain\Factory\TimeFactory;
use JWeiland\Events2\Domain\Model\Event;
use JWeiland\Events2\Domain\Repository\DayRepository;
use JWeiland\Events2\Service\JsonLdService;
use JWeiland\Events2\Tests\Functional\Events2Constants;
use JWeiland\Events2\Tests\Functional\Traits\InsertEventTrait;
use JWeiland\Events2\Utility\DateTimeUtility;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Page\PageRenderer;
use TYPO3\CMS\Core\TypoScript\AST\Node\RootNode;
use TYPO3\CMS\Core\TypoScript\FrontendTypoScript;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Persistence\Generic\Typo3QuerySettings;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Functional test for JsonLdService
 */
class JsonLdServiceTest extends FunctionalTestCase
{
    use InsertEventTrait;

    protected DayRepository $dayRepository;

    protected ServerRequestInterface $request;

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

    protected function setUp(): void
    {
        parent::setUp();

        $frontendTypoScript = new FrontendTypoScript(new RootNode(), [], [], []);
        $frontendTypoScript->setConfigArray([]);
        $frontendTypoScript->setSetupArray([
            'config.' => [
                'tx_extbase.' => [
                    'persistence.' => [
                        'storagePid' => Events2Constants::PAGE_STORAGE,
                    ],
                ],
            ],
        ]);

        $request = new ServerRequest('https://www.example.com/', 'GET');
        $request = $request->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_FE);
        $request = $request->withAttribute('frontend.typoscript', $frontendTypoScript);
        $request = $request->withAttribute('normalizedParams', NormalizedParams::createFromRequest($request));

        $GLOBALS['TYPO3_REQUEST'] = $request;
        $this->request = $request;

        $querySettings = GeneralUtility::makeInstance(Typo3QuerySettings::class);
        $querySettings->setStoragePageIds([Events2Constants::PAGE_STORAGE]);

        $this->dayRepository = GeneralUtility::makeInstance(DayRepository::class);
        $this->dayRepository->setDefaultQuerySettings($querySettings);
    }

    protected function tearDown(): void
    {
        unset(
            $this->dayRepository,
            $this->request,
        );

        parent::tearDown();
    }

    #[Test]
    public function addJsonLdAddsEventBeginDate(): void
    {
        $this->createDurationalEvent();

        $day = $this->dayRepository->findByIdentifier(2);

        $jsonLd = $this->getSubject()->buildJsonLd($day, $this->request);

        self::assertSame(
            $day->getEvent()->getEventBegin()->format('Y-m-d'),
            $jsonLd['startDate'],
        );
    }

    #[Test]
    public function addJsonLdAddsEventEndDate(): void
    {
        $this->createDurationalEvent();

        $day = $this->dayRepository->findByIdentifier(2);

        $jsonLd = $this->getSubject()->buildJsonLd($day, $this->request);

        self::assertSame(
            $day->getEvent()->getEventEnd()->format('Y-m-d'),
            $jsonLd['endDate'],
        );
    }

    #[Test]
    public function addJsonLdAddsTimeStartDate(): void
    {
        $this->createSingleEvent();

        $day = $this->dayRepository->findByIdentifier(1);

        $jsonLd = $this->getSubject()->buildJsonLd($day, $this->request);

        self::assertSame(
            $day->getEvent()->getEventTime()->getTimeBeginAsDateTime()->format('Y-m-d\TH:i:s'),
            $jsonLd['startDate'],
        );
    }

    #[Test]
    public function addJsonLdAddsTimeEntryDate(): void
    {
        $this->createSingleEvent();

        $day = $this->dayRepository->findByIdentifier(1);

        $jsonLd = $this->getSubject()->buildJsonLd($day, $this->request);

        self::assertSame(
            $day->getEvent()->getEventTime()->getTimeEntryAsDateTime()->format('Y-m-d\TH:i:s'),
            $jsonLd['doorTime'],
        );
    }

    #[Test]
    public function addJsonLdAddsDuration(): void
    {
        $this->createSingleEvent();

        $day = $this->dayRepository->findByIdentifier(1);

        $jsonLd = $this->getSubject()->buildJsonLd($day, $this->request);

        [$hours, $minutes] = GeneralUtility::trimExplode(
            ':',
            $day->getEvent()->getEventTime()->getDuration(),
        );

        self::assertSame(
            'PT' . (int)$hours . 'H' . (int)$minutes . 'M',
            $jsonLd['duration'],
        );
    }

    #[Test]
    public function addJsonLdAddsTimeEndDate(): void
    {
        $this->createSingleEvent();

        $day = $this->dayRepository->findByIdentifier(1);

        $jsonLd = $this->getSubject()->buildJsonLd($day, $this->request);

        self::assertSame(
            $day->getEvent()->getEventTime()->getTimeEndAsDateTime()->format('Y-m-d\TH:i:s'),
            $jsonLd['endDate'],
        );
    }

    #[Test]
    public function addJsonLdAddsEventTitle(): void
    {
        $this->createSingleEvent();

        $day = $this->dayRepository->findByIdentifier(1);

        $jsonLd = $this->getSubject()->buildJsonLd($day, $this->request);

        self::assertSame(
            $day->getEvent()->getTitle(),
            $jsonLd['name'],
        );
    }

    #[Test]
    public function addJsonLdAddsEventDescription(): void
    {
        $this->createSingleEvent();

        $day = $this->dayRepository->findByIdentifier(1);

        $jsonLd = $this->getSubject()->buildJsonLd($day, $this->request);

        self::assertSame(
            $day->getEvent()->getDetailInformation(),
            $jsonLd['description'],
        );
    }

    #[Test]
    public function addJsonLdAddsDescriptionOfBackendRteAsPlainText(): void
    {
        $event = new Event();
        $event->setDetailInformation(
            '<p>First line.<br />Second line &amp; "quoted".</p>'
            . "\r\n"
            . '<p>New paragraph.</p>',
        );

        $jsonLd = [];
        (new \ReflectionMethod(JsonLdService::class, 'addDescriptionToData'))->invokeArgs($this->getSubject(), [&$jsonLd, $event]);

        self::assertSame(
            "First line.\nSecond line & \"quoted\".\n\nNew paragraph.",
            $jsonLd['description'],
        );
    }

    #[Test]
    public function addJsonLdAddsDescriptionWithNormalSpacesInsteadOfNonBreakingSpaces(): void
    {
        $event = new Event();
        $event->setDetailInformation("<p>Beginn 10&nbsp;Uhr</p>\r\n<p>&nbsp;</p>\r\n<p>Zweiter Absatz</p>");

        $jsonLd = [];
        (new \ReflectionMethod(JsonLdService::class, 'addDescriptionToData'))->invokeArgs($this->getSubject(), [&$jsonLd, $event]);

        self::assertSame(
            "Beginn 10 Uhr\n\nZweiter Absatz",
            $jsonLd['description'],
        );
    }

    #[Test]
    public function addJsonLdAddsDescriptionWithSeparatedListItems(): void
    {
        $event = new Event();
        $event->setDetailInformation(
            '<h2>Programm</h2>'
            . "\r\n"
            . '<p>Ablauf:</p>'
            . "\r\n"
            . '<ul><li>Eins<ul><li>Eins.a</li></ul></li><li>Zwei&nbsp;Uhr</li></ul>',
        );

        $jsonLd = [];
        (new \ReflectionMethod(JsonLdService::class, 'addDescriptionToData'))->invokeArgs($this->getSubject(), [&$jsonLd, $event]);

        self::assertSame(
            "Programm\n\nAblauf:\n\nEins\nEins.a\nZwei Uhr",
            $jsonLd['description'],
        );
    }

    #[Test]
    public function addJsonLdAddsEventUrl(): void
    {
        $this->createSingleEvent();

        $day = $this->dayRepository->findByIdentifier(1);

        $jsonLd = $this->getSubject()->buildJsonLd($day, $this->request);

        self::assertStringStartsWith(
            'http',
            $jsonLd['url'],
        );
    }

    #[Test]
    public function addJsonLdWithDurationEventWillReturnFreeEntry(): void
    {
        $this->createDurationalEvent();

        $day = $this->dayRepository->findByIdentifier(2);

        $jsonLd = $this->getSubject()->buildJsonLd($day, $this->request);

        self::assertSame(
            'True',
            $jsonLd['isAccessibleForFree'],
        );
    }

    #[Test]
    public function addJsonLdWithSingleEventWillReturnPaidEntry(): void
    {
        $this->createSingleEvent();

        $day = $this->dayRepository->findByIdentifier(1);

        $jsonLd = $this->getSubject()->buildJsonLd($day, $this->request);

        self::assertSame(
            'False',
            $jsonLd['isAccessibleForFree'],
        );
    }

    #[Test]
    public function addJsonLdAddsEventOffer(): void
    {
        $this->createSingleEvent();

        $day = $this->dayRepository->findByIdentifier(1);

        $jsonLd = $this->getSubject()->buildJsonLd($day, $this->request);

        $offer = $jsonLd['offers'][0];

        self::assertSame(
            'Offer',
            $offer['@type'],
        );
        self::assertSame(
            'Ticket Link',
            $offer['name'],
        );
        self::assertSame(
            'https://example.com',
            $offer['url'],
        );
    }

    #[Test]
    public function addJsonLdAddsEventLocation(): void
    {
        $this->createSingleEvent();

        $day = $this->dayRepository->findByIdentifier(1);

        $jsonLd = $this->getSubject()->buildJsonLd($day, $this->request);

        $location = $jsonLd['location'];

        self::assertSame(
            'Place',
            $location['@type'],
        );
        self::assertSame(
            'jweiland.net',
            $location['name'],
        );
        self::assertSame(
            'PostalAddress',
            $location['address']['@type'],
        );
        self::assertSame(
            'Echterdinger Straße 57',
            $location['address']['streetAddress'],
        );
        self::assertSame(
            '70794',
            $location['address']['postalCode'],
        );
        self::assertSame(
            'Filderstadt',
            $location['address']['addressLocality'],
        );
    }

    #[Test]
    public function addJsonLdAddsEventOrganizer(): void
    {
        $this->createSingleEvent();

        $day = $this->dayRepository->findByIdentifier(1);

        $jsonLd = $this->getSubject()->buildJsonLd($day, $this->request);

        $organizer = $jsonLd['organizer'];

        self::assertSame(
            'Organization',
            $organizer['@type'],
        );
        self::assertSame(
            'Jochen',
            $organizer['name'],
        );
        self::assertSame(
            'https://jweiland.net',
            $organizer['url'],
        );
    }

    protected function createSingleEvent(): void
    {
        $eventBegin = new \DateTimeImmutable('first day of this month midnight');
        $eventBegin = $eventBegin
            ->modify('+4 days')
            ->modify('-2 months');

        $this->insertEvent(
            title: 'Birthday',
            eventBegin: $eventBegin,
            timeBegin: '08:00',
            ticketLink: 'https://example.com',
            additionalFields: [
                'detail_information' => 'Happy birthday to you, happy birthday to you, ...',
            ],
            organizer: 'Jochen',
            organizerLink: 'https://jweiland.net',
            location: 'jweiland.net',
        );

        $this->createDayRelations();
    }

    protected function createDurationalEvent(): void
    {
        $eventBegin = new \DateTimeImmutable('first day of this month midnight');
        $eventBegin = $eventBegin
            ->modify('+4 days')
            ->modify('-2 months');

        $eventEnd = $eventBegin->modify('+1 day');

        $this->insertEvent(
            title: 'Week market',
            eventBegin: $eventBegin,
            additionalFields: [
                'event_type' => 'duration',
                'event_end' => (int)$eventEnd->format('U'),
                'free_entry' => 1,
            ],
            organizer: 'Stefan',
            organizerLink: 'https://www.typo3.org',
            location: 'jweiland.net',
        );

        $this->createDayRelations();
    }

    private function getSubject(): JsonLdService
    {
        return new JsonLdService(
            new TimeFactory(new DateTimeUtility()),
            GeneralUtility::makeInstance(PageRenderer::class),
        );
    }
}
