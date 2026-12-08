<?php

declare(strict_types=1);

/*
 * This file is part of the package jweiland/events2.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

namespace JWeiland\Events2\EventListener;

use ApacheSolrForTypo3\Solr\Event\Indexing\BeforeDocumentsAreIndexedEvent;
use JWeiland\Events2\Service\EventService;
use TYPO3\CMS\Core\Attribute\AsEventListener;

/**
 * The end of an event can not be expressed with the SQL query of the Solr
 * index queue, as the user can leave it empty and recurring events have no
 * end at all. Do not index events, which have no next day anymore.
 */
#[AsEventListener('events2/removeExpiredEventsFromSolrIndex')]
final readonly class RemoveExpiredEventsFromSolrIndexEventListener
{
    public function __construct(
        private EventService $eventService,
    ) {}

    public function __invoke(BeforeDocumentsAreIndexedEvent $event): void
    {
        $item = $event->getIndexQueueItem();
        if ($item->getType() !== 'tx_events2_domain_model_event') {
            return;
        }

        if (!$this->eventService->getNextDayForEvent($item->getRecordUid()) instanceof \DateTimeImmutable) {
            $event->setDocuments([]);
        }
    }
}
