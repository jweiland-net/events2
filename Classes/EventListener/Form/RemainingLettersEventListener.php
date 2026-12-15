<?php

declare(strict_types=1);

/*
 * This file is part of the package jweiland/events2.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

namespace JWeiland\Events2\EventListener\Form;

use JWeiland\Events2\Form\FormOwner;
use JWeiland\Events2\Form\RemainingLettersOptions;
use JWeiland\Events2\Form\RichTextFormElementConfigurator;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Form\Domain\Model\FormElements\FormElementInterface;
use TYPO3\CMS\Form\Event\BeforeRenderableIsRenderedEvent;

/**
 * Adds the translated label of the counter of remaining letters as data
 * attribute to each textarea with the attribute "maxlength"
 * ("properties.fluidAdditionalAttributes.maxlength"), which is rendered on
 * the current page of a form of events2 (see FormOwner). The partial
 * RemainingLetters/Textarea.html renders the textarea and loads the
 * JavaScript module with the partial RemainingLetters/LoadAssets.html, see
 * RemainingLettersFormElementConfigurator. Rich text elements are skipped, as the editor replaces the
 * textarea. Without JavaScript, the maxlength and the validators still apply.
 */
#[AsEventListener('events2/remaining-letters')]
final readonly class RemainingLettersEventListener
{
    public const DATA_ATTRIBUTE = 'data-events2-remaining-letters';

    private const FORM_ELEMENT_TYPE = 'Textarea';

    public function __construct(
        private RemainingLettersOptions $remainingLettersOptions,
    ) {}

    public function __invoke(BeforeRenderableIsRenderedEvent $event): void
    {
        $formRuntime = $event->formRuntime;
        $renderable = $event->renderable;
        if (
            !FormOwner::isEvents2Form($formRuntime->getFormDefinition())
            || !$renderable instanceof FormElementInterface
            || !$this->hasMaxLength($renderable)
        ) {
            return;
        }

        $renderable->setProperty('fluidAdditionalAttributes', [
            self::DATA_ATTRIBUTE => $this->remainingLettersOptions->getLabel(),
        ]);
    }

    private function hasMaxLength(FormElementInterface $formElement): bool
    {
        $properties = $formElement->getProperties();
        if ($formElement->getType() !== self::FORM_ELEMENT_TYPE
            || ($properties['dbMapping']['dataType'] ?? '') === RichTextFormElementConfigurator::DATA_TYPE
        ) {
            return false;
        }

        $maxLength = $properties['fluidAdditionalAttributes']['maxlength'] ?? 0;

        return is_numeric($maxLength) && (int)$maxLength > 0;
    }
}
