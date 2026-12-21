<?php

declare(strict_types=1);

/*
 * This file is part of the package jweiland/events2.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

namespace JWeiland\Events2\Tests\Functional\Helper;

use JWeiland\Events2\Domain\Model\Day;
use JWeiland\Events2\Domain\Repository\DayRepository;
use JWeiland\Events2\Helper\ICalendarHelper;
use JWeiland\Events2\Tests\Functional\Events2Constants;
use JWeiland\Events2\Tests\Functional\Traits\InsertEventTrait;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Persistence\Generic\Typo3QuerySettings;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Functional test for ICalendarHelper
 */
class ICalendarHelperTest extends FunctionalTestCase
{
    use InsertEventTrait;

    protected array $coreExtensionsToLoad = [
        'form',
        'reactions',
    ];

    protected array $testExtensionsToLoad = [
        'jweiland/events2',
    ];

    protected array $configurationToUseInTestInstance = [
        'SYS' => [
            'phpTimeZone' => Events2Constants::PHP_TIMEZONE,
        ],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Events2PageTree.csv');
    }

    #[Test]
    public function buildICalExportAddsSiteUrlOfRequestAsProductIdentifier(): void
    {
        $iCal = $this->get(ICalendarHelper::class)->buildICalExport($this->getDay(), $this->buildRequest());

        self::assertStringContainsString("\r\nPRODID:https://www.example.com/subdirectory/\r\n", $iCal);
    }

    #[Test]
    public function buildICalExportContainsEventOfDay(): void
    {
        $iCal = $this->get(ICalendarHelper::class)->buildICalExport($this->getDay(), $this->buildRequest());

        self::assertStringStartsWith("BEGIN:VCALENDAR\r\n", $iCal);
        self::assertStringContainsString("\r\nSUMMARY:Birthday\r\n", $iCal);
        self::assertStringEndsWith('END:VCALENDAR', $iCal);
    }

    private function getDay(): Day
    {
        $this->insertEvent(
            title: 'Birthday',
            eventBegin: new \DateTimeImmutable('tomorrow midnight'),
            timeBegin: '08:00',
        );
        $this->createDayRelations();

        $querySettings = GeneralUtility::makeInstance(Typo3QuerySettings::class);
        $querySettings->setStoragePageIds([Events2Constants::PAGE_STORAGE]);
        $dayRepository = $this->get(DayRepository::class);
        $dayRepository->setDefaultQuerySettings($querySettings);

        $day = $dayRepository->findByIdentifier(1);
        self::assertInstanceOf(Day::class, $day);

        return $day;
    }

    /**
     * Request of an installation in a subdirectory, which differs from the values of the global environment
     */
    private function buildRequest(): ServerRequestInterface
    {
        $request = new ServerRequest(
            'https://www.example.com/subdirectory/',
            'GET',
            null,
            [],
            [
                'HTTP_HOST' => 'www.example.com',
                'HTTPS' => 'on',
                'SCRIPT_NAME' => '/subdirectory/index.php',
            ],
        );

        return $request
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_FE)
            ->withAttribute('normalizedParams', NormalizedParams::createFromRequest($request));
    }
}
