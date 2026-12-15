<?php

declare(strict_types=1);

/*
 * This file is part of the package jweiland/events2.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

namespace JWeiland\Events2\Tests\Unit\EventListener\Form;

use JWeiland\Events2\Event\ModifyRichTextSanitizerConfigurationEvent;
use JWeiland\Events2\EventListener\Form\RichTextEditorEventListener;
use JWeiland\Events2\Form\RichTextEditorOptions;
use JWeiland\Events2\Sanitizer\RichTextSanitizer;
use PHPUnit\Framework\Attributes\Test;
use Psr\EventDispatcher\EventDispatcherInterface;
use TYPO3\CMS\Extbase\Mvc\Request;
use TYPO3\CMS\Form\Domain\Model\FormDefinition;
use TYPO3\CMS\Form\Domain\Model\FormElements\GenericFormElement;
use TYPO3\CMS\Form\Domain\Runtime\FormRuntime;
use TYPO3\CMS\Form\Event\BeforeRenderableIsRenderedEvent;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * Test case.
 */
class RichTextEditorEventListenerTest extends UnitTestCase
{
    private RichTextEditorOptions $richTextEditorOptions;

    private FormRuntime $formRuntime;

    private RichTextEditorEventListener $subject;

    /**
     * @var ModifyRichTextSanitizerConfigurationEvent[]
     */
    private array $dispatchedEvents = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->richTextEditorOptions = $this->createMock(RichTextEditorOptions::class);
        $this->richTextEditorOptions
            ->method('getEditorOptions')
            ->willReturnOnConsecutiveCalls(['language' => 'de'], ['language' => 'en']);

        $this->formRuntime = $this->createMock(FormRuntime::class);
        $this->formRuntime->method('getRequest')->willReturn($this->createMock(Request::class));
        $formDefinition = new FormDefinition('newEvent');
        // Forms of events2 are marked by the ArrayFormFactory of events2
        $formDefinition->setRenderingOption('formOwner', 'events2');
        $this->formRuntime->method('getFormDefinition')->willReturn($formDefinition);

        $this->subject = new RichTextEditorEventListener($this->richTextEditorOptions, new RichTextSanitizer($this->createEventDispatcher()));
    }

    private function createEventDispatcher(): EventDispatcherInterface
    {
        $dispatchedEvents = &$this->dispatchedEvents;

        return new class ($dispatchedEvents) implements EventDispatcherInterface {
            /**
             * @param ModifyRichTextSanitizerConfigurationEvent[] $dispatchedEvents
             */
            public function __construct(private array &$dispatchedEvents) {}

            public function dispatch(object $event): object
            {
                if ($event instanceof ModifyRichTextSanitizerConfigurationEvent) {
                    $event->setAllowedTags([...$event->getAllowedTags(), 'h4']);
                    $this->dispatchedEvents[] = $event;
                }

                return $event;
            }
        };
    }

    #[Test]
    public function beforeRenderingPassesConfigurationOfColumnToEditorOptions(): void
    {
        $element = $this->buildElement('detail-description', 'richText');
        $this->richTextEditorOptions
            ->expects(self::once())
            ->method('getEditorOptions')
            ->with(
                self::anything(),
                self::callback(static fn($configuration): bool => in_array('h4', $configuration->allowedTags, true)),
            );

        ($this->subject)(new BeforeRenderableIsRenderedEvent($element, $this->formRuntime));

        self::assertCount(1, $this->dispatchedEvents);
        self::assertSame('tx_events2_domain_model_event', $this->dispatchedEvents[0]->getTable());
        self::assertSame('detail_information', $this->dispatchedEvents[0]->getColumn());
    }

    #[Test]
    public function beforeRenderingAddsEditorToRichTextElement(): void
    {
        $element = $this->buildElement('detail-description', 'richText');

        ($this->subject)(new BeforeRenderableIsRenderedEvent($element, $this->formRuntime));

        self::assertSame(
            ['class' => 'x', 'data-events2-rich-text' => '{"language":"de"}'],
            $element->getProperties()['fluidAdditionalAttributes'],
        );
    }

    #[Test]
    public function beforeRenderingAddsEditorToEachRichTextElement(): void
    {
        $firstElement = $this->buildElement('detail-description', 'richText');
        $secondElement = $this->buildElement('program', 'richText');

        ($this->subject)(new BeforeRenderableIsRenderedEvent($firstElement, $this->formRuntime));
        ($this->subject)(new BeforeRenderableIsRenderedEvent($secondElement, $this->formRuntime));

        self::assertSame('{"language":"de"}', $firstElement->getProperties()['fluidAdditionalAttributes']['data-events2-rich-text']);
        self::assertSame('{"language":"en"}', $secondElement->getProperties()['fluidAdditionalAttributes']['data-events2-rich-text']);
    }

    #[Test]
    public function beforeRenderingIgnoresPlainTextElement(): void
    {
        $element = $this->buildElement('short-description', 'plainText');
        $this->richTextEditorOptions->expects(self::never())->method('getEditorOptions');

        ($this->subject)(new BeforeRenderableIsRenderedEvent($element, $this->formRuntime));

        self::assertSame(['class' => 'x'], $element->getProperties()['fluidAdditionalAttributes']);
    }

    #[Test]
    public function beforeRenderingIgnoresFormDefinition(): void
    {
        $this->richTextEditorOptions->expects(self::never())->method('getEditorOptions');

        ($this->subject)(new BeforeRenderableIsRenderedEvent(new FormDefinition('newEvent'), $this->formRuntime));
    }

    private function buildElement(string $identifier, string $dataType): GenericFormElement
    {
        $element = new GenericFormElement($identifier, 'Textarea');
        $element->setProperty('dbMapping', ['column' => 'detail_information', 'dataType' => $dataType]);
        $element->setProperty('fluidAdditionalAttributes', ['class' => 'x']);

        return $element;
    }
}
