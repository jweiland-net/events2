<?php

declare(strict_types=1);

/*
 * This file is part of the package jweiland/events2.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

namespace JWeiland\Events2\Helper;

use JWeiland\Events2\Domain\Model\Day;
use JWeiland\Events2\Session\UserSession;
use JWeiland\Events2\Traits\Typo3RequestTrait;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Http\NormalizedParams;

/**
 * Helper class containing various methods to help to build variables for LiteCalendar
 */
readonly class CalendarHelper
{
    use Typo3RequestTrait;

    public function __construct(
        protected DayHelper $dayHelper,
        protected UserSession $userSession,
    ) {}

    public function getCalendarVariables(ServerRequestInterface $request): array
    {
        $variables = $this->getBasicVariables($request);
        $this->addDefaultCalendarVariables($variables);
        $this->addCalendarVariablesByDayParameterFromUrl($variables, $request);
        $this->addCalendarVariablesByUserSession($variables, $request);

        return $variables;
    }

    protected function getBasicVariables(ServerRequestInterface $request): array
    {
        return [
            'siteUrl' => $this->getNormalizedParams($request)->getSiteUrl(),
            'siteId' => $this->getPageArguments($request)->getPageId(),
        ];
    }

    protected function addCalendarVariablesByUserSession(array &$variables, ServerRequestInterface $request): void
    {
        // 1st priority. If a user session was found, we will use stored month/year from session
        $monthAndYear = $this->userSession->getMonthAndYear($request);

        if (isset($monthAndYear['month'], $monthAndYear['year'])) {
            $variables['day'] = '01';
            $variables['month'] = $monthAndYear['month'];
            $variables['year'] = $monthAndYear['year'];
        }
    }

    protected function addCalendarVariablesByDayParameterFromUrl(array &$variables, ServerRequestInterface $request): void
    {
        // 2nd priority. If a day parameter was found in the current URL, use that
        $day = $this->dayHelper->getDayFromUri($request);

        if ($day instanceof Day) {
            $variables['day'] = $day->getDay()->format('d');
            $variables['month'] = $day->getDay()->format('m');
            $variables['year'] = $day->getDay()->format('Y');
        }
    }

    protected function addDefaultCalendarVariables(array &$variables): void
    {
        // Lowest priority. Will be overwritten if day oder user session exists
        $variables['day'] = date('d');
        $variables['month'] = date('m');
        $variables['year'] = date('Y');
    }

    private function getNormalizedParams(ServerRequestInterface $request): NormalizedParams
    {
        $normalizedParams = $request->getAttribute('normalizedParams');

        return $normalizedParams instanceof NormalizedParams
            ? $normalizedParams
            : NormalizedParams::createFromRequest($request);
    }
}
