<?php

declare(strict_types=1);

/*
 * This file is part of the package jweiland/events2.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

namespace JWeiland\Events2\Tests\Functional\EventListener\Form;

use JWeiland\Events2\Domain\Factory\ArrayFormFactory;
use JWeiland\Events2\EventListener\Form\PrefillCategoriesEventListener;
use JWeiland\Events2\Tests\Functional\Events2Constants;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Yaml\Yaml;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Domain\Repository\PageRepository;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Http\Uri;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\TypoScript\AST\Node\RootNode;
use TYPO3\CMS\Core\TypoScript\FrontendTypoScript;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Configuration\ConfigurationManagerInterface;
use TYPO3\CMS\Form\Domain\Model\FormDefinition;
use TYPO3\CMS\Form\Domain\Model\FormElements\GenericFormElement;
use TYPO3\CMS\Form\Event\BeforeRenderableIsAddedToFormEvent;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Functional test for PrefillCategoriesEventListener
 */
class PrefillCategoriesEventListenerTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = [
        'form',
        'reactions',
    ];

    protected array $testExtensionsToLoad = [
        'jweiland/events2',
    ];

    protected array $configurationToUseInTestInstance = [
        'EXTENSIONS' => [
            'events2' => [
                'emailFromAddress' => 'projects@jweiland.net',
                'emailFromName' => 'Stefan Froemken',
                'emailToAddress' => 'hosting@jweiland.net',
                'emailToName' => 'Stefan Froemken',
            ],
        ],
        'SYS' => [
            'phpTimeZone' => Events2Constants::PHP_TIMEZONE,
        ],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        // Cars (1) is the parent of Audi (2) and BMW (3)
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/Events2PageTree.csv');
    }

    public static function settingsDataProvider(): array
    {
        return [
            'setting missing, root category set' => [
                ['rootCategory' => '1'],
                [2 => 'Audi', 3 => 'BMW'],
            ],
            'setting missing, "new" missing as well' => [
                ['rootCategory' => '1', 'new' => []],
                [2 => 'Audi', 3 => 'BMW'],
            ],
            'setting empty, root category set' => [
                ['rootCategory' => '1', 'new' => ['selectableCategoriesForNewEvents' => '']],
                [2 => 'Audi', 3 => 'BMW'],
            ],
            'setting null, root category set' => [
                ['rootCategory' => '1', 'new' => ['selectableCategoriesForNewEvents' => null]],
                [2 => 'Audi', 3 => 'BMW'],
            ],
            'setting and root category missing' => [
                [],
                [],
            ],
            'setting empty, root category empty' => [
                ['rootCategory' => '', 'new' => ['selectableCategoriesForNewEvents' => '']],
                [],
            ],
            'setting with list of category UIDs' => [
                ['rootCategory' => '1', 'new' => ['selectableCategoriesForNewEvents' => '3, 2']],
                [2 => 'Audi', 3 => 'BMW'],
            ],
            'setting with one category UID as string' => [
                ['rootCategory' => '1', 'new' => ['selectableCategoriesForNewEvents' => '3']],
                [3 => 'BMW'],
            ],
            'setting with one category UID as int' => [
                ['rootCategory' => 1, 'new' => ['selectableCategoriesForNewEvents' => 2]],
                [2 => 'Audi'],
            ],
            'setting with category which is no child of root category' => [
                ['rootCategory' => '1', 'new' => ['selectableCategoriesForNewEvents' => '1,3']],
                [3 => 'BMW'],
            ],
            'setting without root category allows top level categories only' => [
                ['new' => ['selectableCategoriesForNewEvents' => '1,2']],
                [1 => 'Cars'],
            ],
            'setting with invalid values only falls back to root category' => [
                ['rootCategory' => '1', 'new' => ['selectableCategoriesForNewEvents' => 'foo,0']],
                [2 => 'Audi', 3 => 'BMW'],
            ],
        ];
    }

    #[Test]
    #[DataProvider('settingsDataProvider')]
    public function initializeFormElementSetsCategoriesAsOptions(array $settings, array $expectedOptions): void
    {
        $formElement = $this->buildFormElement('categories');

        $this->buildSubject($settings)(new BeforeRenderableIsAddedToFormEvent($formElement));

        self::assertSame(
            $expectedOptions,
            $formElement->getProperties()['options'],
        );
    }

    /**
     * The event is dispatched for all forms of the installation, also for forms
     * of the core and of other extensions with the same identifiers
     */
    #[Test]
    public function initializeFormElementWithFormOfOtherOwnerDoesNotSetOptions(): void
    {
        foreach (['', 'clubdirectory'] as $formOwner) {
            $formElement = $this->buildFormElement('categories', $formOwner);

            $this->buildSubject(['rootCategory' => '1'])(new BeforeRenderableIsAddedToFormEvent($formElement));

            self::assertArrayNotHasKey('options', $formElement->getProperties());
        }
    }

    #[Test]
    public function initializeFormElementWithOtherFormElementDoesNotSetOptions(): void
    {
        $formElement = $this->buildFormElement('weekday');

        $this->buildSubject(['rootCategory' => '1'])(new BeforeRenderableIsAddedToFormEvent($formElement));

        self::assertArrayNotHasKey(
            'options',
            $formElement->getProperties(),
        );
    }

    /**
     * Proves that the PSR-14 listener is registered and called by the form factory of events2
     */
    #[Test]
    public function buildNewEventFormSetsCategoriesAsOptionsViaEventDispatcher(): void
    {
        $frontendTypoScript = new FrontendTypoScript(new RootNode(), [], [], []);
        $frontendTypoScript->setSetupArray([
            'plugin.' => [
                'tx_events2.' => ['settings.' => [
                    'rootCategory' => '1',
                    'new.' => ['selectableCategoriesForNewEvents' => '2,3'],
                ]],
            ],
        ]);
        $request = (new ServerRequest('https://www.example.com/'))
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_FE)
            ->withAttribute('frontend.typoscript', $frontendTypoScript)
            ->withAttribute('language', new SiteLanguage(0, 'en_US.UTF-8', new Uri('https://www.example.com/'), []));
        $GLOBALS['TYPO3_REQUEST'] = $request;
        $this->get(ConfigurationManagerInterface::class)->setRequest($request);

        $formDefinition = $this->get(ArrayFormFactory::class)->build(
            Yaml::parseFile(GeneralUtility::getFileAbsFileName('EXT:events2/Configuration/Form/NewEvent.form.yaml')),
            'standard',
            $request,
        );

        self::assertSame(
            [2 => 'Audi', 3 => 'BMW'],
            $formDefinition->getElementByIdentifier('categories')->getProperties()['options'],
        );
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['TYPO3_REQUEST']);

        parent::tearDown();
    }

    private function buildSubject(array $settings): PrefillCategoriesEventListener
    {
        $configurationManagerMock = $this->createMock(ConfigurationManagerInterface::class);
        $configurationManagerMock
            ->method('getConfiguration')
            ->with(ConfigurationManagerInterface::CONFIGURATION_TYPE_SETTINGS, 'Events2', 'Management')
            ->willReturn($settings);

        return new PrefillCategoriesEventListener(
            $this->get(PageRepository::class),
            $configurationManagerMock,
            $this->get(ConnectionPool::class),
            $this->get(TcaSchemaFactory::class),
        );
    }

    /**
     * @param string $formOwner Rendering option "formOwner". Forms of events2 are marked by its ArrayFormFactory.
     */
    private function buildFormElement(string $identifier, string $formOwner = 'events2'): GenericFormElement
    {
        $formElement = new GenericFormElement($identifier, 'MultiCheckbox');
        $formDefinition = new FormDefinition('newEvent');
        if ($formOwner !== '') {
            $formDefinition->setRenderingOption('formOwner', $formOwner);
        }
        $formElement->setParentRenderable($formDefinition);

        return $formElement;
    }
}
