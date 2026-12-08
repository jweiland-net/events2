<?php

declare(strict_types=1);

/*
 * This file is part of the package jweiland/events2.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

namespace JWeiland\Events2\EventListener;

use ApacheSolrForTypo3\Solr\Domain\Search\ResultSet\Result\SearchResult;
use ApacheSolrForTypo3\Solr\Event\Search\AfterSearchHasBeenExecutedEvent;
use ApacheSolrForTypo3\Solr\GarbageCollector;
use JWeiland\Events2\Service\EventService;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Add the field "nextDay" to the event records of the Solr search results.
 * Events without a next day are removed from the search results and from
 * the Solr index.
 */
#[AsEventListener('events2/addNextDayToSolrSearchResults')]
final readonly class AddNextDayToSolrSearchResultsEventListener
{
    private const EVENT_TABLE = 'tx_events2_domain_model_event';

    public function __construct(
        private EventService $eventService,
    ) {}

    public function __invoke(AfterSearchHasBeenExecutedEvent $event): void
    {
        $searchResults = $event->getSearchResultSet()->getSearchResults();
        foreach ($searchResults->getArrayCopy() as $key => $searchResult) {
            if (!$searchResult instanceof SearchResult || $searchResult['type'] !== self::EVENT_TABLE) {
                continue;
            }

            $eventUid = (int)$searchResult['uid'];
            $nextDay = $this->eventService->getNextDayForEvent($eventUid);
            if ($nextDay instanceof \DateTimeImmutable) {
                $searchResult->setField('nextDay', (int)$nextDay->format('U'));
                continue;
            }

            $this->getGarbageCollector()->collectGarbage(self::EVENT_TABLE, $eventUid);
            unset($searchResults[$key]);
        }
    }

    /**
     * Not injected, as DI can not resolve the class if EXT:solr is not installed
     */
    private function getGarbageCollector(): GarbageCollector
    {
        return GeneralUtility::makeInstance(GarbageCollector::class);
    }
}
