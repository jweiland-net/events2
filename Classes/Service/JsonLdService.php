<?php

declare(strict_types=1);

/*
 * This file is part of the package jweiland/events2.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

namespace JWeiland\Events2\Service;

use JWeiland\Events2\Converter\RteContentConverter;
use JWeiland\Events2\Domain\Factory\TimeFactory;
use JWeiland\Events2\Domain\Model\Day;
use JWeiland\Events2\Domain\Model\Event;
use JWeiland\Events2\Domain\Model\Link;
use JWeiland\Events2\Domain\Model\Location;
use JWeiland\Events2\Domain\Model\Organizer;
use JWeiland\Events2\Domain\Model\Time;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Page\PageRenderer;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Domain\Model\FileReference;
use TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer;

/**
 * Extract various information from an event/day to build a json-ld string
 */
class JsonLdService
{
    protected const DATE_FORMAT = 'Y-m-d';

    protected const DATE_TIME_FORMAT = 'Y-m-d\TH:i:s';

    protected const BASE_DATA = [
        '@context' => 'http://schema.org',
        '@type' => 'Event',
    ];

    public function __construct(
        protected readonly TimeFactory $timeFactory,
        protected readonly PageRenderer $pageRenderer,
        protected readonly RteContentConverter $rteContentConverter = new RteContentConverter(),
    ) {}

    /**
     * Read values from day and event record to build a json-ld string for page header
     */
    public function addJsonLdToPageHeader(Day $day, ServerRequestInterface $request): void
    {
        // as long as all JS methods will render a script-tag with the type "text/javascript", we have to
        // add our own script-Tag
        $this->pageRenderer->addHeaderData(
            sprintf(
                '<script type="application/ld+json">%s</script>',
                json_encode($this->buildJsonLd($day, $request), JSON_THROW_ON_ERROR),
            ),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function buildJsonLd(Day $day, ServerRequestInterface $request): array
    {
        $data = self::BASE_DATA;
        $time = $this->timeFactory->getTimeForDay($day);
        if ($time instanceof Time) {
            $this->addStartDateOfTimeToData($data, $time);
            $this->addStartDateOfEventToData($data, $day->getEvent());
            $this->addDoorTimeOfTimeToData($data, $time);
            $this->addDurationToData($data, $time);
            $this->addEndDateOfTimeToData($data, $time);
        } else {
            $this->addStartDateOfEventToData($data, $day->getEvent());
        }

        $this->addEndDateOfEventToData($data, $day->getEvent());
        $this->addNameToData($data, $day->getEvent());
        $this->addDescriptionToData($data, $day->getEvent());
        $this->addUrlToData($data, $request);
        $this->addLocationToData($data, $day->getEvent(), $request);
        $this->addOrganizerToData($data, $day->getEvent(), $request);
        $this->addImageToData($data, $day->getEvent(), $request);
        $this->addOfferToData($data, $day->getEvent(), $request);
        $this->addIsAccessibleForFreeToData($data, $day->getEvent());

        return $data;
    }

    /**
     * If an event has a Time record, we add startDate by time_begin column
     *
     * @link: https://schema.org/DateTime
     */
    protected function addStartDateOfTimeToData(array &$data, Time $time): void
    {
        if ($time->getTimeBeginAsDateTime() instanceof \DateTimeImmutable) {
            $data['startDate'] = $time->getTimeBeginAsDateTime()->format(self::DATE_TIME_FORMAT);
        }
    }

    /**
     * If an event has a Time record, we add doorTime by time_entry column
     *
     * @link: https://schema.org/DateTime
     */
    protected function addDoorTimeOfTimeToData(array &$data, Time $time): void
    {
        if ($time->getTimeEntryAsDateTime() instanceof \DateTimeImmutable) {
            $data['doorTime'] = $time->getTimeEntryAsDateTime()->format(self::DATE_TIME_FORMAT);
        }
    }

    /**
     * Add duration to data
     *
     * @link: https://schema.org/Duration
     */
    protected function addDurationToData(array &$data, Time $time): void
    {
        if ($time->getDuration() && preg_match('#\d\d:\d\d#', $time->getDuration())) {
            [$hours, $minutes] = GeneralUtility::trimExplode(':', $time->getDuration());
            $data['duration'] = sprintf(
                'PT%dH%dM',
                (int)$hours,
                (int)$minutes,
            );
        }
    }

    /**
     * If an event has a Time record, we add endDate by time_end column
     *
     * @link: https://schema.org/DateTime
     */
    protected function addEndDateOfTimeToData(array &$data, Time $time): void
    {
        if ($time->getTimeEndAsDateTime() instanceof \DateTimeImmutable) {
            $data['endDate'] = $time->getTimeEndAsDateTime()->format(self::DATE_TIME_FORMAT);
        }
    }

    /**
     * If an event does not have any Time records, we add startDate by event_begin column
     *
     * @link: https://schema.org/Date
     */
    protected function addStartDateOfEventToData(array &$data, Event $event): void
    {
        if (!empty($data['startDate'])) {
            return;
        }

        if (!$event->getEventBegin() instanceof \DateTimeImmutable) {
            return;
        }

        $data['startDate'] = $event->getEventBegin()->format(self::DATE_FORMAT);
    }

    /**
     * If an event does not have any Time records, we add endDate by event_end column
     *
     * @link: https://schema.org/Date
     */
    protected function addEndDateOfEventToData(array &$data, Event $event): void
    {
        if (!empty($data['endDate'])) {
            return;
        }

        if ($event->getEventType() !== 'duration') {
            return;
        }

        if (!$event->getEventEnd() instanceof \DateTimeImmutable) {
            return;
        }

        $data['endDate'] = $event->getEventEnd()->format(self::DATE_FORMAT);
    }

    /**
     * Add name to data
     *
     * @link: https://schema.org/name
     */
    protected function addNameToData(array &$data, Event $event): void
    {
        $data['name'] = strip_tags($event->getTitle());
    }

    /**
     * Add description to data
     *
     * @link: https://schema.org/description
     */
    protected function addDescriptionToData(array &$data, Event $event): void
    {
        // strip_tags() would glue the words of "<br />" and "</p><p>" together.
        // Not all search engines treat U+00A0 like a space, so use normal spaces.
        $data['description'] = $this->rteContentConverter->convertHtmlToPlainText(
            $event->getDetailInformation(),
            false,
        );
    }

    /**
     * Add event URL to data
     *
     * @link: https://schema.org/URL
     */
    protected function addUrlToData(array &$data, ServerRequestInterface $request): void
    {
        $data['url'] = rawurldecode($this->getNormalizedParams($request)->getRequestUrl());
    }

    /**
     * Add information to data if event is for free
     *
     * @link: https://schema.org/isAccessibleForFree
     */
    protected function addIsAccessibleForFreeToData(array &$data, Event $event): void
    {
        $data['isAccessibleForFree'] = $event->getFreeEntry() ? 'True' : 'False';
    }

    /**
     * Add URL for offer to data
     *
     * @link: https://schema.org/Offer
     */
    protected function addOfferToData(array &$data, Event $event, ServerRequestInterface $request): void
    {
        if ($event->getTicketLink() instanceof Link) {
            $data['offers'] = [
                0 => [
                    '@type' => 'Offer',
                    'name' => $event->getTicketLink()->getTitle(),
                    'url' => $this->getUrlFromParameter($request, $event->getTicketLink()->getLink()),
                ],
            ];
        }
    }

    /**
     * Add Location to data
     *
     * @link: https://schema.org/Place
     * @link: https://schema.org/PostalAddress
     */
    protected function addLocationToData(array &$data, Event $event, ServerRequestInterface $request): void
    {
        if ($event->getLocation() instanceof Location) {
            $data['location'] = [
                '@type' => 'Place',
                'name' => $event->getLocation()->getLocation(),
                'address' => [
                    '@type' => 'PostalAddress',
                    'streetAddress' => $event->getLocation()->getStreet() . ' ' . $event->getLocation()->getHouseNumber(),
                    'postalCode' => $event->getLocation()->getZip(),
                    'addressLocality' => $event->getLocation()->getCity(),
                ],
            ];
            if ($event->getLocation()->getLink() instanceof Link) {
                $data['location']['url'] = $this->getUrlFromParameter($request, $event->getLocation()->getLink()->getLink());
            }
        }
    }

    /**
     * Add Organizer to data
     *
     * @link: https://schema.org/Organization
     */
    protected function addOrganizerToData(array &$data, Event $event, ServerRequestInterface $request): void
    {
        if ($event->getFirstOrganizer() instanceof Organizer) {
            $data['organizer'] = [
                '@type' => 'Organization',
                'name' => $event->getFirstOrganizer()->getOrganizer(),
            ];
            if ($event->getFirstOrganizer()->getLink() instanceof Link) {
                $data['organizer']['url'] = $this->getUrlFromParameter(
                    $request,
                    $event->getFirstOrganizer()
                        ->getLink()
                        ->getLink(),
                );
            }
        }
    }

    /**
     * Add image to data
     *
     * @link: https://schema.org/ImageObject
     */
    protected function addImageToData(array &$data, Event $event, ServerRequestInterface $request): void
    {
        $image = $event->getFirstImage();
        if (!$image instanceof FileReference) {
            return;
        }

        $resource = $image->getOriginalResource();
        if (!$resource instanceof \TYPO3\CMS\Core\Resource\FileReference) {
            return;
        }

        $contentUrl = $this->getAbsoluteUrl($request, (string)$resource->getPublicUrl());
        if ($contentUrl === '') {
            return;
        }

        $data['image'] = [
            '@type' => 'ImageObject',
            'caption' => $resource->getTitle(),
            'contentSize' => $resource->getSize(),
            'contentUrl' => $contentUrl,
            'url' => rawurldecode($this->getNormalizedParams($request)->getRequestUrl()),
            'description' => $resource->getDescription(),
        ];
    }

    /**
     * FAL returns the public URL of a file relative to the host (e.g.
     * "/fileadmin/image.png", incl. the path of a subdirectory installation),
     * or as full URL for storages with an absolute base URI like a CDN. So
     * the host of the request is prepended to paths only. Prepending the
     * base of the site would duplicate the path of the site.
     */
    protected function getAbsoluteUrl(ServerRequestInterface $request, string $publicUrl): string
    {
        if ($publicUrl === '') {
            return '';
        }

        // locationHeaderUrl() keeps protocol relative URLs of a CDN without scheme
        if (str_starts_with($publicUrl, '//')) {
            return ($this->getNormalizedParams($request)->isHttps() ? 'https:' : 'http:') . $publicUrl;
        }

        return GeneralUtility::locationHeaderUrl($publicUrl, $request);
    }

    /**
     * Create URL from parameter
     */
    protected function getUrlFromParameter(ServerRequestInterface $request, string $parameter): string
    {
        $contentObject = GeneralUtility::makeInstance(ContentObjectRenderer::class);
        $contentObject->setRequest($request);

        return $contentObject->typoLink_URL(
            [
                'parameter' => $parameter,
                'forceAbsoluteUrl' => true,
            ],
        );
    }

    private function getNormalizedParams(ServerRequestInterface $request): NormalizedParams
    {
        $normalizedParams = $request->getAttribute('normalizedParams');

        return $normalizedParams instanceof NormalizedParams
            ? $normalizedParams
            : NormalizedParams::createFromRequest($request);
    }
}
