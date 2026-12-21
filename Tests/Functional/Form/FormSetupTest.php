<?php

declare(strict_types=1);

/*
 * This file is part of the package jweiland/events2.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

namespace JWeiland\Events2\Tests\Functional\Form;

use PHPUnit\Framework\Attributes\Test;
use Psr\Log\NullLogger;
use Symfony\Component\Yaml\Yaml;
use TYPO3\CMS\Core\Configuration\Loader\YamlFileLoader;
use TYPO3\CMS\Core\Utility\ArrayUtility;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Form\Mvc\Configuration\ConfigurationManagerInterface;
use TYPO3\CMS\Form\Mvc\Configuration\InheritancesResolverService;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use TYPO3Fluid\Fluid\View\TemplatePaths;

/**
 * The form set of events2 is auto-discovered and loaded for all forms of the
 * installation. It must not change the mails of other forms.
 */
class FormSetupTest extends FunctionalTestCase
{
    private const CORE_FORM_SET = 'EXT:form/Configuration/Form/Base/config.yaml';

    private const FORM_DEFINITION = __DIR__ . '/../../../Configuration/Form/NewEvent.form.yaml';

    private const TEMPLATE_PATH = 'EXT:events2/Resources/Private/FormFramework/Templates/Finishers/Email/';

    protected array $coreExtensionsToLoad = [
        'form',
        'reactions',
    ];

    protected array $testExtensionsToLoad = [
        'jweiland/events2',
    ];

    #[Test]
    public function formSetupKeepsEmailFinisherOfCore(): void
    {
        self::assertSame(
            $this->getPrototypeOfCore()['finishersDefinition']['EmailToReceiver'],
            $this->getPrototype()['finishersDefinition']['EmailToReceiver'],
        );
    }

    #[Test]
    public function formSetupKeepsTranslationFilesOfCore(): void
    {
        self::assertSame(
            $this->getPrototypeOfCore()['formElementsDefinition']['Form']['renderingOptions']['translation'],
            $this->getPrototype()['formElementsDefinition']['Form']['renderingOptions']['translation'],
        );
    }

    #[Test]
    public function formSetupRegistersSaveEventFinisher(): void
    {
        self::assertArrayHasKey('SaveEventFinisher', $this->getPrototype()['finishersDefinition']);
    }

    #[Test]
    public function formSetupRegistersValidatorsAndFormElement(): void
    {
        $prototype = $this->getPrototype();

        self::assertArrayHasKey('Url', $prototype['validatorsDefinition']);
        self::assertArrayHasKey('YouTube', $prototype['validatorsDefinition']);
        self::assertArrayHasKey('Events2Location', $prototype['formElementsDefinition']);
    }

    #[Test]
    public function formSetupAllowsFormDefinitionsOfEvents2(): void
    {
        self::assertContains(
            'EXT:events2/Configuration/Form/',
            $this->get(ConfigurationManagerInterface::class)
                ->getYamlConfiguration([], true)['persistenceManager']['allowedExtensionPaths'],
        );
    }

    #[Test]
    public function eventFormUsesOwnTranslationFile(): void
    {
        $formDefinition = Yaml::parseFile(self::FORM_DEFINITION);

        self::assertSame(
            'EXT:events2/Resources/Private/Language/locallang_ext_form.xlf',
            $formDefinition['renderingOptions']['translation']['translationFiles'][20],
        );
    }

    #[Test]
    public function eventFormUsesOwnMailTemplate(): void
    {
        $options = $this->getEmailFinisherOptionsOfEventForm();

        self::assertSame('EventModeration', $options['templateName']);
        self::assertSame(self::TEMPLATE_PATH, end($options['templateRootPaths']));

        $templatePaths = new TemplatePaths();
        $templatePaths->setTemplateRootPaths(array_map(GeneralUtility::getFileAbsFileName(...), $options['templateRootPaths']));
        foreach (['html', 'txt'] as $format) {
            self::assertSame(
                GeneralUtility::getFileAbsFileName(self::TEMPLATE_PATH . 'EventModeration.' . $format),
                $templatePaths->resolveTemplateFileForControllerAndActionAndFormat('Default', 'EventModeration', $format),
            );
        }
    }

    #[Test]
    public function mailTemplateUsesModerationTokenOfFinisher(): void
    {
        foreach (['html', 'txt'] as $format) {
            $template = (string)file_get_contents(GeneralUtility::getFileAbsFileName(self::TEMPLATE_PATH . 'EventModeration.' . $format));

            self::assertStringContainsString('{finisherVariableProvider.SaveEvent.moderationToken}', $template);
        }
    }

    /**
     * Options of EmailToReceiver like FormDefinition::createFinisher() merges them
     *
     * @return array<string, mixed>
     */
    private function getEmailFinisherOptionsOfEventForm(): array
    {
        $options = $this->getPrototype()['finishersDefinition']['EmailToReceiver']['options'];
        $formDefinition = Yaml::parseFile(self::FORM_DEFINITION);
        foreach ($formDefinition['finishers'] as $finisher) {
            if ($finisher['identifier'] === 'EmailToReceiver') {
                ArrayUtility::mergeRecursiveWithOverrule($options, $finisher['options']);
            }
        }
        ksort($options['templateRootPaths']);

        return $options;
    }

    /**
     * Prototype "standard" of all auto-discovered form sets
     *
     * @return array<string, mixed>
     */
    private function getPrototype(): array
    {
        return $this->get(ConfigurationManagerInterface::class)
            ->getYamlConfiguration([], true)['prototypes']['standard'];
    }

    /**
     * Prototype "standard" of the base set of EXT:form only
     *
     * @return array<string, mixed>
     */
    private function getPrototypeOfCore(): array
    {
        $configuration = (new YamlFileLoader(new NullLogger()))->load(self::CORE_FORM_SET);

        return InheritancesResolverService::create($configuration)
            ->getResolvedConfiguration()['prototypes']['standard'];
    }
}
