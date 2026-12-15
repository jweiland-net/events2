<?php

declare(strict_types=1);

/*
 * This file is part of the package jweiland/events2.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

namespace JWeiland\Events2\Tests\Unit\EventListener\Form;

use JWeiland\Events2\EventListener\Form\RemainingLettersEventListener;
use JWeiland\Events2\Form\RemainingLettersOptions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use TYPO3\CMS\Form\Domain\Model\FormDefinition;
use TYPO3\CMS\Form\Domain\Model\FormElements\GenericFormElement;
use TYPO3\CMS\Form\Domain\Runtime\FormRuntime;
use TYPO3\CMS\Form\Event\BeforeRenderableIsRenderedEvent;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * Test case.
 */
class RemainingLettersEventListenerTest extends UnitTestCase
{
    private RemainingLettersOptions&MockObject $remainingLettersOptions;

    private FormRuntime&MockObject $formRuntime;

    private RemainingLettersEventListener $subject;

    protected function setUp(): void
    {
        parent::setUp();

        $this->remainingLettersOptions = $this->createMock(RemainingLettersOptions::class);
        $this->remainingLettersOptions->method('getLabel')->willReturn('Noch %s Zeichen');

        $this->formRuntime = $this->createMock(FormRuntime::class);
        $formDefinition = new FormDefinition('newEvent');
        // Forms of events2 are marked by the ArrayFormFactory of events2
        $formDefinition->setRenderingOption('formOwner', 'events2');
        $this->formRuntime->method('getFormDefinition')->willReturn($formDefinition);

        $this->subject = new RemainingLettersEventListener($this->remainingLettersOptions);
    }

    #[Test]
    public function beforeRenderingAddsLabelToTextareaWithMaxLength(): void
    {
        $element = $this->buildElement('Textarea', ['maxlength' => 255], 'plainText');

        ($this->subject)(new BeforeRenderableIsRenderedEvent($element, $this->formRuntime));

        self::assertSame(
            ['maxlength' => 255, 'data-events2-remaining-letters' => 'Noch %s Zeichen'],
            $element->getProperties()['fluidAdditionalAttributes'],
        );
    }

    public static function elementsWithoutCounterDataProvider(): array
    {
        return [
            'textarea without maxlength' => ['Textarea', ['class' => 'x'], 'plainText'],
            'textarea with empty maxlength' => ['Textarea', ['maxlength' => ''], 'plainText'],
            'textarea with maxlength 0' => ['Textarea', ['maxlength' => '0'], 'plainText'],
            'textarea with invalid maxlength' => ['Textarea', ['maxlength' => 'foo'], 'plainText'],
            'rich text element with maxlength' => ['Textarea', ['maxlength' => 255], 'richText'],
            'text field with maxlength' => ['Text', ['maxlength' => 255], 'plainText'],
        ];
    }

    #[Test]
    #[DataProvider('elementsWithoutCounterDataProvider')]
    public function beforeRenderingIgnoresElementsWithoutCounter(
        string $type,
        array $additionalAttributes,
        string $dataType,
    ): void {
        $element = $this->buildElement($type, $additionalAttributes, $dataType);
        $this->remainingLettersOptions->expects(self::never())->method('getLabel');

        ($this->subject)(new BeforeRenderableIsRenderedEvent($element, $this->formRuntime));

        self::assertSame($additionalAttributes, $element->getProperties()['fluidAdditionalAttributes']);
    }

    #[Test]
    public function beforeRenderingIgnoresFormDefinition(): void
    {
        $this->remainingLettersOptions->expects(self::never())->method('getLabel');

        ($this->subject)(new BeforeRenderableIsRenderedEvent(new FormDefinition('newEvent'), $this->formRuntime));
    }

    private function buildElement(string $type, array $additionalAttributes, string $dataType): GenericFormElement
    {
        $element = new GenericFormElement('short-description', $type);
        $element->setParentRenderable($this->formRuntime->getFormDefinition());
        $element->setProperty('dbMapping', ['column' => 'teaser', 'dataType' => $dataType]);
        $element->setProperty('fluidAdditionalAttributes', $additionalAttributes);

        return $element;
    }
}
