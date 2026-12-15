<?php

declare(strict_types=1);

/*
 * This file is part of the package jweiland/events2.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

namespace JWeiland\Events2\Session;

use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Utility\MathUtility;
use TYPO3\CMS\Frontend\Authentication\FrontendUserAuthentication;

/**
 * Stores the month and year selected in LiteCalendar in the session of the frontend user of the given request
 */
final readonly class UserSession
{
    private const SESSION_KEY = 'events2MonthAndYearForCalendar';

    /**
     * @return array{month?: string, year?: string} Empty, if no month and year was stored before
     */
    public function getMonthAndYear(ServerRequestInterface $request): array
    {
        $monthAndYear = $this->getFrontendUser($request)?->getKey('ses', self::SESSION_KEY);

        return is_array($monthAndYear) ? $monthAndYear : [];
    }

    public function setMonthAndYear(ServerRequestInterface $request, int $month, int $year): void
    {
        $this->getFrontendUser($request)?->setAndSaveSessionData(
            self::SESSION_KEY,
            [
                'month' => str_pad((string)MathUtility::forceIntegerInRange($month, 1, 12), 2, '0', STR_PAD_LEFT),
                'year' => (string)MathUtility::forceIntegerInRange($year, 1970),
            ],
        );
    }

    private function getFrontendUser(ServerRequestInterface $request): ?FrontendUserAuthentication
    {
        $frontendUser = $request->getAttribute('frontend.user');

        return $frontendUser instanceof FrontendUserAuthentication ? $frontendUser : null;
    }
}
