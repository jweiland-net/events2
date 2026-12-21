<?php

declare(strict_types=1);

/*
 * This file is part of the package jweiland/events2.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

namespace JWeiland\Events2\Tests\Functional\Service;

use JWeiland\Events2\Configuration\ExtConf;
use JWeiland\Events2\Service\DayGeneratorService;
use JWeiland\Events2\Service\Result\DateTimeResult;
use JWeiland\Events2\Service\TimeService;
use JWeiland\Events2\Tests\Functional\Events2Constants;
use JWeiland\Events2\Utility\DateTimeUtility;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\EventDispatcher\EventDispatcher;
use TYPO3\CMS\Core\Log\Logger;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Test case for class \JWeiland\Events2\Service\DayGeneratorService.
 */
class DayGeneratorServiceTest extends FunctionalTestCase
{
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

    #[Test]
    public function getDateTimeStorageForEventWithMissingEventTypeThrowsException(): void
    {
        $loggerMock = $this->createMock(Logger::class);
        $loggerMock
            ->expects(self::atLeastOnce())
            ->method('error')
            ->willReturnMap([
                [self::stringContains('Error occurred while building DateTime objects'), null],
                [self::stringContains('It does not contain mandatory property: event_type'), null],
            ]);

        $eventRecord = [
            'uid' => 123,
        ];

        $subject = new DayGeneratorService(
            self::createStub(TimeService::class),
            new ExtConf(recurringFuture: 12),
            new DateTimeUtility(),
            GeneralUtility::makeInstance(EventDispatcher::class),
            $loggerMock,
            $this->get(TcaSchemaFactory::class),
        );

        self::assertSame(
            [],
            $subject
                ->getDayGeneratorResultForEventRecord($eventRecord)
                ->getDateTimeResultStorageSorted()
                ->getArrayCopy(),
        );
    }

    #[Test]
    public function getDateTimeStorageForEventWithMissingEventBeginThrowsException(): void
    {
        $loggerMock = $this->createMock(Logger::class);
        $loggerMock
            ->expects(self::atLeastOnce())
            ->method('error')
            ->willReturnMap([
                [self::stringContains('Error occurred while building DateTime objects'), null],
                [self::stringContains('It does not contain mandatory property: event_begin'), null],
            ]);

        $eventRecord = [
            'uid' => 123,
            'event_type' => 'duration',
        ];

        $subject = new DayGeneratorService(
            self::createStub(TimeService::class),
            new ExtConf(recurringFuture: 12),
            new DateTimeUtility(),
            GeneralUtility::makeInstance(EventDispatcher::class),
            $loggerMock,
            $this->get(TcaSchemaFactory::class),
        );

        self::assertSame(
            [],
            $subject
                ->getDayGeneratorResultForEventRecord($eventRecord)
                ->getDateTimeResultStorageSorted()
                ->getArrayCopy(),
        );
    }

    #[Test]
    public function getDateTimeStorageForEventWithEmptyEventTypeThrowsException(): void
    {
        $loggerMock = $this->createMock(Logger::class);
        $loggerMock
            ->expects(self::atLeastOnce())
            ->method('error')
            ->willReturnMap([
                [self::stringContains('Error occurred while building DateTime objects'), null],
                [self::stringContains('Column "event_type" can not be empty'), null],
            ]);

        $eventRecord = [
            'uid' => 123,
            'event_type' => '',
            'event_begin' => 0,
            'event_end' => 0,
            'recurring_end' => 0,
            'xth' => 31,
            'weekday' => 127,
            'each_weeks' => 0,
            'each_months' => 0,
            'exceptions' => [],
        ];

        $subject = new DayGeneratorService(
            self::createStub(TimeService::class),
            new ExtConf(recurringFuture: 12),
            new DateTimeUtility(),
            GeneralUtility::makeInstance(EventDispatcher::class),
            $loggerMock,
            $this->get(TcaSchemaFactory::class),
        );

        self::assertSame(
            [],
            $subject
                ->getDayGeneratorResultForEventRecord($eventRecord)
                ->getDateTimeResultStorageSorted()
                ->getArrayCopy(),
        );
    }

    #[Test]
    public function getDateTimeStorageForEventWithEmptyEventEndForDurationalEventsThrowsException(): void
    {
        $loggerMock = $this->createMock(Logger::class);
        $loggerMock
            ->expects(self::atLeastOnce())
            ->method('error')
            ->willReturnMap([
                [self::stringContains('Error occurred while building DateTime objects'), null],
                [self::stringContains('If event_type is set to "duration" column "event_end" has to be set'), null],
            ]);

        $eventRecord = [
            'uid' => 123,
            'event_type' => 'duration',
            'event_begin' => 0,
            'event_end' => 0,
            'recurring_end' => 0,
            'xth' => 31,
            'weekday' => 127,
            'each_weeks' => 0,
            'each_months' => 0,
            'exceptions' => [],
        ];

        $subject = new DayGeneratorService(
            self::createStub(TimeService::class),
            new ExtConf(recurringFuture: 12),
            new DateTimeUtility(),
            GeneralUtility::makeInstance(EventDispatcher::class),
            $loggerMock,
            $this->get(TcaSchemaFactory::class),
        );

        self::assertSame(
            [],
            $subject->getDayGeneratorResultForEventRecord($eventRecord)
                ->getDateTimeResultStorageSorted()
                ->getArrayCopy(),
        );
    }

    #[Test]
    public function getDateTimeStorageForEventWithEmptyEventBeginThrowsException(): void
    {
        $loggerMock = $this->createMock(Logger::class);
        $loggerMock
            ->expects(self::atLeastOnce())
            ->method('error')
            ->willReturnMap([
                [self::stringContains('Error occurred while building DateTime objects'), null],
                [self::stringContains('Column "event_begin" can not be empty'), null],
            ]);

        $eventRecord = [
            'uid' => 123,
            'event_type' => 'single',
            'event_begin' => 0,
            'event_end' => 0,
            'recurring_end' => 0,
            'xth' => 31,
            'weekday' => 127,
            'each_weeks' => 0,
            'each_months' => 0,
            'exceptions' => [],
        ];

        $subject = new DayGeneratorService(
            self::createStub(TimeService::class),
            new ExtConf(recurringFuture: 12),
            new DateTimeUtility(),
            GeneralUtility::makeInstance(EventDispatcher::class),
            $loggerMock,
            $this->get(TcaSchemaFactory::class),
        );

        self::assertSame(
            [],
            $subject
                ->getDayGeneratorResultForEventRecord($eventRecord)
                ->getDateTimeResultStorageSorted()
                ->getArrayCopy(),
        );
    }

    #[Test]
    public function getDateTimeStorageForEventWithRecurringWeeksResetsTimeToMidnight(): void
    {
        $eventBegin = new \DateTimeImmutable('yesterday 15:38:24');
        $recurringEnd = new \DateTimeImmutable('+6 weeks 15:38:24');
        $eventRecord = [
            'uid' => 123,
            'event_type' => 'recurring',
            'event_begin' => (int)$eventBegin->format('U'),
            'event_end' => 0,
            'recurring_end' => (int)$recurringEnd->format('U'),
            'xth' => 31,
            'weekday' => 127,
            'each_weeks' => 1,
            'each_months' => 0,
            'exceptions' => [],
        ];

        $subject = new DayGeneratorService(
            self::createStub(TimeService::class),
            new ExtConf(recurringFuture: 12),
            new DateTimeUtility(),
            GeneralUtility::makeInstance(EventDispatcher::class),
            self::createStub(Logger::class),
            $this->get(TcaSchemaFactory::class),
        );

        $dateTimeEntries = $subject
            ->getDayGeneratorResultForEventRecord($eventRecord)
            ->getDateTimeResultStorageSorted()
            ->getArrayCopy();

        foreach ($dateTimeEntries as $dateTimeResult) {
            self::assertSame(
                '00:00:00',
                $dateTimeResult->getDate()->format('H:i:s'),
            );
        }
    }

    #[Test]
    public function getDateTimeStorageForEventWithRecurringOverEachWeekAddsThreeDaysToStorage(): void
    {
        $eventBegin = new \DateTimeImmutable('midnight');
        $nextWeek = $eventBegin->modify('+7 days');
        $recurringEnd = $eventBegin->modify('+14 days');

        $eventRecord = [
            'uid' => 123,
            'event_type' => 'recurring',
            'event_begin' => (int)$eventBegin->format('U'),
            'event_end' => 0,
            'recurring_end' => (int)$recurringEnd->format('U'),
            'xth' => 31,
            'weekday' => 127,
            'each_weeks' => 1,
            'each_months' => 0,
            'exceptions' => [],
        ];

        $subject = new DayGeneratorService(
            self::createStub(TimeService::class),
            new ExtConf(recurringFuture: 12),
            new DateTimeUtility(),
            GeneralUtility::makeInstance(EventDispatcher::class),
            self::createStub(Logger::class),
            $this->get(TcaSchemaFactory::class),
        );

        $expectedDays = [];
        $expectedDays[$eventBegin->format('U')] = new DateTimeResult($eventBegin, false);
        $expectedDays[$nextWeek->format('U')] = new DateTimeResult($nextWeek, false);
        $expectedDays[$recurringEnd->format('U')] = new DateTimeResult($recurringEnd, false);

        $dateTimeEntries = $subject
            ->getDayGeneratorResultForEventRecord($eventRecord)
            ->getDateTimeResultStorageSorted()
            ->getArrayCopy();

        self::assertEquals(
            $expectedDays,
            $dateTimeEntries,
        );
    }

    #[Test]
    public function getDateTimeStorageForEventWithRecurringOverEachWeekReturnsDateTimesWithTimezoneType3(): void
    {
        $eventBegin = new \DateTimeImmutable('midnight');
        $recurringEnd = $eventBegin->modify('+14 days');

        $eventRecord = [
            'uid' => 123,
            'event_type' => 'recurring',
            'event_begin' => (int)$eventBegin->format('U'),
            'event_end' => 0,
            'recurring_end' => (int)$recurringEnd->format('U'),
            'xth' => 31,
            'weekday' => 127,
            'each_weeks' => 1,
            'each_months' => 0,
            'exceptions' => [],
        ];

        $subject = new DayGeneratorService(
            self::createStub(TimeService::class),
            new ExtConf(recurringFuture: 12),
            new DateTimeUtility(),
            GeneralUtility::makeInstance(EventDispatcher::class),
            self::createStub(Logger::class),
            $this->get(TcaSchemaFactory::class),
        );

        $dateTimeEntries = $subject
            ->getDayGeneratorResultForEventRecord($eventRecord)
            ->getDateTimeResultStorageSorted()
            ->getArrayCopy();

        foreach ($dateTimeEntries as $dateTimeResult) {
            self::assertIsArray($dateTimeResult->getDate()->getTimezone()->getLocation());
        }
    }

    #[Test]
    public function getDateTimeStorageForEventWithRecurringOverTwoWeeksAddsDaysToStorage(): void
    {
        $eventBegin = new \DateTimeImmutable('midnight');
        $recurringEnd = $eventBegin->modify('+14 days');

        $eventRecord = [
            'uid' => 123,
            'event_type' => 'recurring',
            'event_begin' => (int)$eventBegin->format('U'),
            'event_end' => 0,
            'recurring_end' => (int)$recurringEnd->format('U'),
            'xth' => 31,
            'weekday' => 127,
            'each_weeks' => 2,
            'each_months' => 0,
            'exceptions' => [],
        ];

        $subject = new DayGeneratorService(
            self::createStub(TimeService::class),
            new ExtConf(recurringFuture: 12),
            new DateTimeUtility(),
            GeneralUtility::makeInstance(EventDispatcher::class),
            self::createStub(Logger::class),
            $this->get(TcaSchemaFactory::class),
        );

        $expectedDays = [];
        $expectedDays[$eventBegin->format('U')] = new DateTimeResult($eventBegin, false);
        $expectedDays[$recurringEnd->format('U')] = new DateTimeResult($recurringEnd, false);

        self::assertEquals(
            $expectedDays,
            $subject
                ->getDayGeneratorResultForEventRecord($eventRecord)
                ->getDateTimeResultStorageSorted()
                ->getArrayCopy(),
        );
    }

    /**
     * Testing DST handling is tricky for three reasons:
     *
     * 1. DayGeneratorService works in the PHP default timezone. The test
     *    containers run in UTC, which has no DST at all, so the test sets
     *    Europe/Berlin explicitly and restores the original timezone after.
     * 2. Expected dates must be created as local midnight in that timezone.
     *    Calculating them from timestamps or with a fixed number of seconds
     *    (14 * 86400) results in 23:00 or 01:00 on one side of the switch.
     * 3. The service has no injectable clock. It only generates days inside
     *    "now - recurringPast" and "now + recurringFuture". The event uses
     *    the last Sunday of October of the previous year (DST ends at 03:00,
     *    so midnight is still CEST, 14 days later is CET). These dates are
     *    always between 2 and 24 months in the past, so they stay inside
     *    the window of 24 months, no matter whether the test runs in summer
     *    or winter time.
     */
    #[Test]
    public function getDateTimeStorageForEventWithRecurringWeeksWillKeepDaylightSavingTime(): void
    {
        $originalTimeZone = date_default_timezone_get();
        date_default_timezone_set('Europe/Berlin');

        try {
            $this->assertRecurringWeeksKeepDaylightSavingTime();
        } finally {
            date_default_timezone_set($originalTimeZone);
        }
    }

    private function assertRecurringWeeksKeepDaylightSavingTime(): void
    {
        $previousYear = (int)(new \DateTimeImmutable('now'))->format('Y') - 1;
        $expectedBegin = new \DateTimeImmutable('last sunday of october ' . $previousYear . ' midnight');
        $expectedEnd = $expectedBegin->modify('+14 days');

        // Both dates must be on different sides of the DST switch
        self::assertSame('CEST', $expectedBegin->format('T'));
        self::assertSame('CET', $expectedEnd->format('T'));

        $eventRecord = [
            'uid' => 123,
            'event_type' => 'recurring',
            'event_begin' => (int)$expectedBegin->format('U'),
            'event_end' => 0,
            'recurring_end' => (int)$expectedEnd->format('U'),
            'xth' => 31,
            'weekday' => 127,
            'each_weeks' => 2,
            'each_months' => 0,
            'exceptions' => [],
        ];

        $subject = new DayGeneratorService(
            self::createStub(TimeService::class),
            new ExtConf(
                recurringPast: 24,
                recurringFuture: 12,
            ),
            new DateTimeUtility(),
            GeneralUtility::makeInstance(EventDispatcher::class),
            self::createStub(Logger::class),
            $this->get(TcaSchemaFactory::class),
        );

        $dateTimeResults = $subject
            ->getDayGeneratorResultForEventRecord($eventRecord)
            ->getDateTimeResultStorageSorted()
            ->getArrayCopy();

        self::assertEquals(
            [
                $expectedBegin->format('U') => new DateTimeResult($expectedBegin, false),
                $expectedEnd->format('U') => new DateTimeResult($expectedEnd, false),
            ],
            $dateTimeResults,
        );
        self::assertSame('00:00 CET', end($dateTimeResults)->getDate()->format('H:i T'));
    }

    #[Test]
    public function getDateTimeStorageForEventWithRecurringOverEachMonthAddsThreeDaysToStorage(): void
    {
        $eventBegin = new \DateTimeImmutable('first day of this month midnight');
        $eventBegin = $eventBegin->modify('+25 days');
        $nextMonth = $eventBegin->modify('+1 months');
        $recurringEnd = $eventBegin->modify('+2 months');

        $eventRecord = [
            'uid' => 123,
            'event_type' => 'recurring',
            'event_begin' => (int)$eventBegin->format('U'),
            'event_end' => 0,
            'recurring_end' => (int)$recurringEnd->format('U'),
            'xth' => 31,
            'weekday' => 127,
            'each_weeks' => 0,
            'each_months' => 1,
            'exceptions' => [],
        ];

        $expectedDays = [];
        $expectedDays[$eventBegin->format('U')] = new DateTimeResult($eventBegin, false);
        $expectedDays[$nextMonth->format('U')] = new DateTimeResult($nextMonth, false);
        $expectedDays[$recurringEnd->format('U')] = new DateTimeResult($recurringEnd, false);

        $subject = new DayGeneratorService(
            self::createStub(TimeService::class),
            new ExtConf(
                recurringPast: 1,
                recurringFuture: 12,
            ),
            new DateTimeUtility(),
            GeneralUtility::makeInstance(EventDispatcher::class),
            self::createStub(Logger::class),
            $this->get(TcaSchemaFactory::class),
        );

        $dateTimeEntries = $subject
            ->getDayGeneratorResultForEventRecord($eventRecord)
            ->getDateTimeResultStorageSorted()
            ->getArrayCopy();

        self::assertEquals(
            $expectedDays,
            $dateTimeEntries,
        );

        // test for the correct TimezoneType, else times are not DST save
        foreach ($dateTimeEntries as $dateTimeResult) {
            self::assertIsArray($dateTimeResult->getDate()->getTimezone()->getLocation());
        }
    }

    #[Test]
    public function getDateTimeStorageForEventWithRecurringOverTwoMonthsAddsDaysToStorage(): void
    {
        $eventBegin = new \DateTimeImmutable('midnight');
        $recurringEnd = $eventBegin->modify('+2 months');

        $eventRecord = [
            'uid' => 123,
            'event_type' => 'recurring',
            'event_begin' => (int)$eventBegin->format('U'),
            'event_end' => 0,
            'recurring_end' => (int)$recurringEnd->format('U'),
            'xth' => 31,
            'weekday' => 127,
            'each_weeks' => 0,
            'each_months' => 2,
            'exceptions' => [],
        ];

        $expectedDays = [];
        $expectedDays[$eventBegin->format('U')] = new DateTimeResult($eventBegin, false);
        $expectedDays[$recurringEnd->format('U')] = new DateTimeResult($recurringEnd, false);

        $subject = new DayGeneratorService(
            self::createStub(TimeService::class),
            new ExtConf(
                recurringFuture: 12,
            ),
            new DateTimeUtility(),
            GeneralUtility::makeInstance(EventDispatcher::class),
            self::createStub(Logger::class),
            $this->get(TcaSchemaFactory::class),
        );

        self::assertEquals(
            $expectedDays,
            $subject
                ->getDayGeneratorResultForEventRecord($eventRecord)
                ->getDateTimeResultStorageSorted()
                ->getArrayCopy(),
        );
    }

    /**
     * There is a special condition in DayGenerator::getDateToStartCalculatingFrom why we have to do this test
     */
    #[Test]
    public function getDateTimeStorageForEventWithRecurringOverTwoMonthsAndVeryEarlyEventDateAddsDayToStorage(): void
    {
        $eventBegin = new \DateTimeImmutable('-4 months midnight');
        $recurringEnd = $eventBegin->modify('+2 months');

        $eventRecord = [
            'uid' => 123,
            'event_type' => 'recurring',
            'event_begin' => (int)$eventBegin->format('U'),
            'event_end' => 0,
            'recurring_end' => (int)$recurringEnd->format('U'),
            'xth' => 31,
            'weekday' => 127,
            'each_weeks' => 0,
            'each_months' => 2,
            'exceptions' => [],
        ];

        $expectedDays = [];
        $expectedDays[$recurringEnd->format('U')] = new DateTimeResult($recurringEnd, false);

        $subject = new DayGeneratorService(
            self::createStub(TimeService::class),
            new ExtConf(
                recurringPast: 3,
                recurringFuture: 12,
            ),
            new DateTimeUtility(),
            GeneralUtility::makeInstance(EventDispatcher::class),
            self::createStub(Logger::class),
            $this->get(TcaSchemaFactory::class),
        );

        self::assertEquals(
            $expectedDays,
            $subject
                ->getDayGeneratorResultForEventRecord($eventRecord)
                ->getDateTimeResultStorageSorted()
                ->getArrayCopy(),
        );
    }

    #[Test]
    public function getDateTimeStorageForEventWithRecurringOverEachMonthAndTwoWeeksAddsDaysToStorage(): void
    {
        $eventBegin = new \DateTimeImmutable('midnight');
        $nextEvent = $eventBegin->modify('+1 months +2 weeks');
        $lastEvent = $nextEvent->modify('+1 months +2 weeks');
        $recurringEnd = $eventBegin->modify('+3 months');

        $eventRecord = [
            'uid' => 123,
            'event_type' => 'recurring',
            'event_begin' => (int)$eventBegin->format('U'),
            'event_end' => 0,
            'recurring_end' => (int)$recurringEnd->format('U'),
            'xth' => 31,
            'weekday' => 127,
            'each_weeks' => 2,
            'each_months' => 1,
            'exceptions' => [],
        ];

        $expectedDays = [];
        $expectedDays[$eventBegin->format('U')] = new DateTimeResult($eventBegin, false);
        $expectedDays[$nextEvent->format('U')] = new DateTimeResult($nextEvent, false);
        $expectedDays[$lastEvent->format('U')] = new DateTimeResult($lastEvent, false);

        $subject = new DayGeneratorService(
            self::createStub(TimeService::class),
            new ExtConf(
                recurringFuture: 12,
            ),
            new DateTimeUtility(),
            GeneralUtility::makeInstance(EventDispatcher::class),
            self::createStub(Logger::class),
            $this->get(TcaSchemaFactory::class),
        );

        self::assertEquals(
            $expectedDays,
            $subject
                ->getDayGeneratorResultForEventRecord($eventRecord)
                ->getDateTimeResultStorageSorted()
                ->getArrayCopy(),
        );
    }

    #[Test]
    public function getDateTimeStorageForEventWithRecurringAndEqualEventBeginAndEventEndResultsInOneDayInStorage(): void
    {
        $eventBegin = new \DateTimeImmutable('midnight');

        $eventRecord = [
            'uid' => 123,
            'event_type' => 'recurring',
            'event_begin' => (int)$eventBegin->format('U'),
            'event_end' => 0,
            'recurring_end' => (int)$eventBegin->format('U'),
            'xth' => 31,
            'weekday' => 127,
            'each_weeks' => 0,
            'each_months' => 0,
            'exceptions' => [],
        ];

        $subject = new DayGeneratorService(
            self::createStub(TimeService::class),
            new ExtConf(
                recurringFuture: 12,
            ),
            new DateTimeUtility(),
            GeneralUtility::makeInstance(EventDispatcher::class),
            self::createStub(Logger::class),
            $this->get(TcaSchemaFactory::class),
        );

        self::assertEquals(
            [
                $eventBegin->format('U') => new DateTimeResult($eventBegin, false),
            ],
            $subject
                ->getDayGeneratorResultForEventRecord($eventRecord)
                ->getDateTimeResultStorageSorted()
                ->getArrayCopy(),
        );
    }

    #[Test]
    public function getDateTimeStorageForEventWithGivenWeekdaysResultsInAddedDaysInStorage(): void
    {
        $eventBegin = new \DateTimeImmutable('next saturday midnight');
        $recurringEnd = $eventBegin->modify('+8 days');

        $eventRecord = [
            'uid' => 123,
            'event_type' => 'recurring',
            'event_begin' => (int)$eventBegin->format('U'),
            'event_end' => 0,
            'recurring_end' => (int)$recurringEnd->format('U'),
            'xth' => 31, // all
            'weekday' => 87, // mo, tu, we, fr, su
            'each_weeks' => 0,
            'each_months' => 0,
            'exceptions' => [],
        ];

        $tempDate = $eventBegin;
        $expectedDays = [];
        $tempDate = $tempDate->modify('+1 day');
        $expectedDays[$tempDate->format('U')] = new DateTimeResult($tempDate, false); // add sunday
        $tempDate = $tempDate->modify('+1 day');
        $expectedDays[$tempDate->format('U')] = new DateTimeResult($tempDate, false); // add monday
        $tempDate = $tempDate->modify('+1 day');
        $expectedDays[$tempDate->format('U')] = new DateTimeResult($tempDate, false); // add tuesday
        $tempDate = $tempDate->modify('+1 day');
        $expectedDays[$tempDate->format('U')] = new DateTimeResult($tempDate, false); // add wednesday
        $tempDate = $tempDate->modify('+2 day');
        $expectedDays[$tempDate->format('U')] = new DateTimeResult($tempDate, false); // add friday
        $tempDate = $tempDate->modify('+2 day');
        $expectedDays[$tempDate->format('U')] = new DateTimeResult($tempDate, false); // add sunday
        ksort($expectedDays);

        $subject = new DayGeneratorService(
            self::createStub(TimeService::class),
            new ExtConf(
                recurringFuture: 12,
            ),
            new DateTimeUtility(),
            GeneralUtility::makeInstance(EventDispatcher::class),
            self::createStub(Logger::class),
            $this->get(TcaSchemaFactory::class),
        );

        self::assertEquals(
            $expectedDays,
            $subject
                ->getDayGeneratorResultForEventRecord($eventRecord)
                ->getDateTimeResultStorageSorted()
                ->getArrayCopy(),
        );
    }

    /**
     * This test also checks for leap years.
     */
    #[Test]
    public function getDateTimeStorageForEventWithGivenXthsResultsInAddedDaysInStorage(): void
    {
        // $eventBegin has to start with a month beginning with a Thursday
        $eventBegin = new \DateTimeImmutable('first day of next month midnight');
        while (
            (int)$eventBegin->format('N') !== 4
            || (int)$eventBegin->format('n') === 2
        ) {
            $eventBegin = $eventBegin->modify('next month');
        }
        $eventBegin = $eventBegin->modify('+16 days'); // First day of the month (1) + 16 = 17. Of month. Must be Saturday
        $recurringEnd = $eventBegin->modify('+22 days'); // 07th or 08th of next month. Regarding if the month has 30 or 31 days

        $eventRecord = [
            'uid' => 123,
            'event_type' => 'recurring',
            'event_begin' => (int)$eventBegin->format('U'),
            'event_end' => 0,
            'recurring_end' => (int)$recurringEnd->format('U'),
            'xth' => 21, // 1st, 3rd, 5th
            'weekday' => 18, // Tuesday, Friday
            'each_weeks' => 0,
            'each_months' => 0,
            'exceptions' => [],
        ];

        $tempDate = $eventBegin;
        $expectedDays = [];
        $tempDate = $tempDate->modify('+3 day');
        $expectedDays[$tempDate->format('U')] = new DateTimeResult($tempDate, false); // add 3rd Tuesday 20th of the month
        $tempDate = $tempDate->modify('+10 day');
        $expectedDays[$tempDate->format('U')] = new DateTimeResult($tempDate, false); // add 5th Friday 30th of the month
        $tempDate = $tempDate->modify('+4 day');
        $expectedDays[$tempDate->format('U')] = new DateTimeResult($tempDate, false); // add 1st Tuesday 3rd of the next month
        $tempDate = $tempDate->modify('+3 day');
        $expectedDays[$tempDate->format('U')] = new DateTimeResult($tempDate, false); // add 1st Friday 6th of the next month
        ksort($expectedDays);

        $subject = new DayGeneratorService(
            self::createStub(TimeService::class),
            new ExtConf(
                recurringFuture: 12,
            ),
            new DateTimeUtility(),
            GeneralUtility::makeInstance(EventDispatcher::class),
            self::createStub(Logger::class),
            $this->get(TcaSchemaFactory::class),
        );

        self::assertEquals(
            $expectedDays,
            $subject
                ->getDayGeneratorResultForEventRecord($eventRecord)
                ->getDateTimeResultStorageSorted()
                ->getArrayCopy(),
        );
    }

    #[Test]
    public function getDateTimeStorageForEventWithEventEndAddsDaysToStorage(): void
    {
        $eventBegin = new \DateTimeImmutable();
        $eventBegin = $eventBegin->modify('midnight');
        $recurringEnd = new \DateTimeImmutable();
        $recurringEnd = $recurringEnd->modify('midnight');
        $recurringEnd = $recurringEnd->modify('+4 days');

        $eventRecord = [
            'uid' => 123,
            'event_type' => 'recurring',
            'event_begin' => (int)$eventBegin->format('U'),
            'event_end' => 0,
            'recurring_end' => (int)$recurringEnd->format('U'),
            'xth' => 31,
            'weekday' => 127,
            'each_weeks' => 0,
            'each_months' => 0,
            'exceptions' => [],
        ];

        $tempDate = $eventBegin;
        $expectedDays = [];
        for ($i = 0; $i < 5; ++$i) {
            $expectedDays[$tempDate->format('U')] = new DateTimeResult($tempDate, false);
            $tempDate = $tempDate->modify('+1 day');
        }

        $subject = new DayGeneratorService(
            self::createStub(TimeService::class),
            new ExtConf(
                recurringFuture: 12,
            ),
            new DateTimeUtility(),
            GeneralUtility::makeInstance(EventDispatcher::class),
            self::createStub(Logger::class),
            $this->get(TcaSchemaFactory::class),
        );

        self::assertEquals(
            $expectedDays,
            $subject
                ->getDayGeneratorResultForEventRecord($eventRecord)
                ->getDateTimeResultStorageSorted()
                ->getArrayCopy(),
        );
    }

    #[Test]
    public function getDateTimeStorageForEventWithEventBeginAddsOneDayToStorage(): void
    {
        $eventBegin = new \DateTimeImmutable();
        $eventBegin = $eventBegin->modify('midnight');

        $eventRecord = [
            'uid' => 123,
            'event_type' => 'single',
            'event_begin' => (int)$eventBegin->format('U'),
            'event_end' => 0,
            'recurring_end' => 0,
            'xth' => 31,
            'weekday' => 127,
            'each_weeks' => 0,
            'each_months' => 0,
            'exceptions' => [],
        ];

        $subject = new DayGeneratorService(
            self::createStub(TimeService::class),
            new ExtConf(
                recurringFuture: 12,
            ),
            new DateTimeUtility(),
            GeneralUtility::makeInstance(EventDispatcher::class),
            self::createStub(Logger::class),
            $this->get(TcaSchemaFactory::class),
        );

        self::assertEquals(
            [
                $eventBegin->format('U') => new DateTimeResult($eventBegin, false),
            ],
            $subject
                ->getDayGeneratorResultForEventRecord($eventRecord)
                ->getDateTimeResultStorageSorted()
                ->getArrayCopy(),
        );
    }

    #[Test]
    public function getDateTimeStorageForEventWithAddExceptionAddsOneDayInStorage(): void
    {
        $eventBegin = new \DateTimeImmutable('midnight');
        $recurringEnd = $eventBegin->modify('+7 days');
        $tomorrow = $eventBegin->modify('tomorrow');

        $eventRecord = [
            'uid' => 123,
            'event_type' => 'recurring',
            'event_begin' => (int)$eventBegin->format('U'),
            'event_end' => 0,
            'recurring_end' => (int)$recurringEnd->format('U'),
            'xth' => 31,
            'weekday' => 127,
            'each_weeks' => 1,
            'each_months' => 0,
            'exceptions' => [
                1 => [
                    'hidden' => 0,
                    'exception_type' => 'Add',
                    'exception_date' => (int)$tomorrow->format('U'),
                    'show_anyway' => 0,
                ],
            ],
        ];

        $subject = new DayGeneratorService(
            self::createStub(TimeService::class),
            new ExtConf(
                recurringFuture: 12,
            ),
            new DateTimeUtility(),
            GeneralUtility::makeInstance(EventDispatcher::class),
            self::createStub(Logger::class),
            $this->get(TcaSchemaFactory::class),
        );

        self::assertEquals(
            [
                $eventBegin->format('U') => new DateTimeResult($eventBegin, false),
                $tomorrow->format('U') => new DateTimeResult($tomorrow, false),
                $recurringEnd->format('U') => new DateTimeResult($recurringEnd, false),
            ],
            $subject
                ->getDayGeneratorResultForEventRecord($eventRecord)
                ->getDateTimeResultStorageSorted()
                ->getArrayCopy(),
        );
    }

    #[Test]
    public function getDateTimeStorageForEventWithHiddenAddExceptionWillNotAddDayInStorage(): void
    {
        $eventBegin = new \DateTimeImmutable('midnight');
        $recurringEnd = $eventBegin->modify('+7 days');
        $tomorrow = $eventBegin->modify('tomorrow');

        $eventRecord = [
            'uid' => 123,
            'event_type' => 'recurring',
            'event_begin' => (int)$eventBegin->format('U'),
            'event_end' => 0,
            'recurring_end' => (int)$recurringEnd->format('U'),
            'xth' => 31,
            'weekday' => 127,
            'each_weeks' => 1,
            'each_months' => 0,
            'exceptions' => [
                1 => [
                    'hidden' => 1,
                    'exception_type' => 'Add',
                    'exception_date' => (int)$tomorrow->format('U'),
                    'show_anyway' => 0,
                ],
            ],
        ];

        $subject = new DayGeneratorService(
            self::createStub(TimeService::class),
            new ExtConf(
                recurringFuture: 12,
            ),
            new DateTimeUtility(),
            GeneralUtility::makeInstance(EventDispatcher::class),
            self::createStub(Logger::class),
            $this->get(TcaSchemaFactory::class),
        );

        self::assertEquals(
            [
                $eventBegin->format('U') => new DateTimeResult($eventBegin, false),
                $recurringEnd->format('U') => new DateTimeResult($recurringEnd, false),
            ],
            $subject
                ->getDayGeneratorResultForEventRecord($eventRecord)
                ->getDateTimeResultStorageSorted()
                ->getArrayCopy(),
        );
    }

    #[Test]
    public function getDateTimeStorageForEventWithAddExceptionOutOfAllowedRangeDoesNotAddDayInStorage(): void
    {
        $eventBegin = new \DateTimeImmutable('today midnight');
        $lastYear = $eventBegin->modify('-1 year');

        $eventRecord = [
            'uid' => 123,
            'event_type' => 'single',
            'event_begin' => (int)$eventBegin->format('U'),
            'event_end' => 0,
            'recurring_end' => 0,
            'xth' => 31,
            'weekday' => 127,
            'each_weeks' => 0,
            'each_months' => 0,
            'exceptions' => [
                1 => [
                    'hidden' => 0,
                    'exception_type' => 'Add',
                    'exception_date' => (int)$lastYear->format('U'),
                    'show_anyway' => 0,
                ],
            ],
        ];

        $subject = new DayGeneratorService(
            self::createStub(TimeService::class),
            new ExtConf(
                recurringFuture: 12,
            ),
            new DateTimeUtility(),
            GeneralUtility::makeInstance(EventDispatcher::class),
            self::createStub(Logger::class),
            $this->get(TcaSchemaFactory::class),
        );

        $dateTimeEntries = $subject
            ->getDayGeneratorResultForEventRecord($eventRecord)
            ->getDateTimeResultStorageSorted()
            ->getArrayCopy();

        // assertEquals will only check for correct dates, but not for different timezoneTypes
        self::assertEquals(
            [
                $eventBegin->format('U') => new DateTimeResult($eventBegin, false),
            ],
            $dateTimeEntries,
        );

        foreach ($dateTimeEntries as $dateTimeResult) {
            self::assertIsArray($dateTimeResult->getDate()->getTimezone()->getLocation());
        }
    }

    #[Test]
    public function getDateTimeStorageForDurationalEvents(): void
    {
        $eventBegin = new \DateTimeImmutable('midnight');
        $tomorrow = $eventBegin->modify('tomorrow');

        $eventRecord = [
            'uid' => 123,
            'event_type' => 'duration',
            'event_begin' => (int)$eventBegin->format('U'),
            'event_end' => (int)$tomorrow->format('U'),
            'recurring_end' => 0,
            'xth' => 31,
            'weekday' => 127,
            'each_weeks' => 0,
            'each_months' => 0,
            'exceptions' => [],
        ];

        $subject = new DayGeneratorService(
            self::createStub(TimeService::class),
            new ExtConf(
                recurringFuture: 12,
            ),
            new DateTimeUtility(),
            GeneralUtility::makeInstance(EventDispatcher::class),
            self::createStub(Logger::class),
            $this->get(TcaSchemaFactory::class),
        );

        self::assertEquals(
            [
                $eventBegin->format('U') => new DateTimeResult($eventBegin, false),
                $tomorrow->format('U') => new DateTimeResult($tomorrow, false),
            ],
            $subject
                ->getDayGeneratorResultForEventRecord($eventRecord)
                ->getDateTimeResultStorageSorted()
                ->getArrayCopy(),
        );
    }

    #[Test]
    public function getDateTimeStorageForEventWithRemoveExceptionRemovesOneDayFromStorage(): void
    {
        $eventBegin = new \DateTimeImmutable('midnight');
        $tomorrow = $eventBegin->modify('tomorrow');

        $eventRecord = [
            'uid' => 123,
            'event_type' => 'duration',
            'event_begin' => (int)$eventBegin->format('U'),
            'event_end' => (int)$tomorrow->format('U'),
            'recurring_end' => 0,
            'xth' => 31,
            'weekday' => 127,
            'each_weeks' => 0,
            'each_months' => 0,
            'exceptions' => [
                1 => [
                    'hidden' => 0,
                    'exception_type' => 'Remove',
                    'exception_date' => (int)$eventBegin->format('U'),
                    'show_anyway' => 0,
                ],
            ],
        ];

        $subject = new DayGeneratorService(
            self::createStub(TimeService::class),
            new ExtConf(
                recurringFuture: 12,
            ),
            new DateTimeUtility(),
            GeneralUtility::makeInstance(EventDispatcher::class),
            self::createStub(Logger::class),
            $this->get(TcaSchemaFactory::class),
        );

        self::assertEquals(
            [
                $tomorrow->format('U') => new DateTimeResult($tomorrow, false),
            ],
            $subject
                ->getDayGeneratorResultForEventRecord($eventRecord)
                ->getDateTimeResultStorageSorted()
                ->getArrayCopy(),
        );
    }

    #[Test]
    public function getDateTimeStorageForEventWithRemoveExceptionButShowAnywayWillNotRemoveDayFromStorage(): void
    {
        $eventBegin = new \DateTimeImmutable('midnight');
        $tomorrow = $eventBegin->modify('tomorrow');

        $eventRecord = [
            'uid' => 123,
            'event_type' => 'duration',
            'event_begin' => (int)$eventBegin->format('U'),
            'event_end' => (int)$tomorrow->format('U'),
            'recurring_end' => 0,
            'xth' => 31,
            'weekday' => 127,
            'each_weeks' => 0,
            'each_months' => 0,
            'exceptions' => [
                1 => [
                    'hidden' => 0,
                    'exception_type' => 'Remove',
                    'exception_date' => (int)$eventBegin->format('U'),
                    'show_anyway' => 1,
                ],
            ],
        ];

        $subject = new DayGeneratorService(
            self::createStub(TimeService::class),
            new ExtConf(
                recurringFuture: 12,
            ),
            new DateTimeUtility(),
            GeneralUtility::makeInstance(EventDispatcher::class),
            self::createStub(Logger::class),
            $this->get(TcaSchemaFactory::class),
        );

        self::assertEquals(
            [
                $eventBegin->format('U') => new DateTimeResult($eventBegin, true),
                $tomorrow->format('U') => new DateTimeResult($tomorrow, false),
            ],
            $subject
                ->getDayGeneratorResultForEventRecord($eventRecord)
                ->getDateTimeResultStorageSorted()
                ->getArrayCopy(),
        );
    }

    #[Test]
    public function getDateTimeStorageForEventWithTimeExceptionWillNotAddDateTimeToStorage(): void
    {
        $eventBegin = new \DateTimeImmutable('midnight');
        $tomorrow = $eventBegin->modify('tomorrow');
        $exceptionDate = new \DateTimeImmutable('+4 days midnight');

        $eventRecord = [
            'uid' => 123,
            'event_type' => 'duration',
            'event_begin' => (int)$eventBegin->format('U'),
            'event_end' => (int)$tomorrow->format('U'),
            'recurring_end' => 0,
            'xth' => 31,
            'weekday' => 127,
            'each_weeks' => 0,
            'each_months' => 0,
            'exceptions' => [
                1 => [
                    'hidden' => 0,
                    'exception_type' => 'Time',
                    'exception_date' => (int)$exceptionDate->format('U'),
                    'show_anyway' => 0,
                ],
            ],
        ];

        $expectedDays = [];
        $expectedDays[$eventBegin->format('U')] = new DateTimeResult($eventBegin, false);
        $expectedDays[$tomorrow->format('U')] = new DateTimeResult($tomorrow, false);

        $subject = new DayGeneratorService(
            self::createStub(TimeService::class),
            new ExtConf(
                recurringFuture: 12,
            ),
            new DateTimeUtility(),
            GeneralUtility::makeInstance(EventDispatcher::class),
            self::createStub(Logger::class),
            $this->get(TcaSchemaFactory::class),
        );

        self::assertEquals(
            $expectedDays,
            $subject
                ->getDayGeneratorResultForEventRecord($eventRecord)
                ->getDateTimeResultStorageSorted()
                ->getArrayCopy(),
        );
    }

    #[Test]
    public function getDateTimeStorageForEventWithInfoExceptionWillNotAddDateTimeToStorage(): void
    {
        $eventBegin = new \DateTimeImmutable('midnight');
        $tomorrow = $eventBegin->modify('tomorrow');
        $exceptionDate = new \DateTimeImmutable('+4 days midnight');

        $eventRecord = [
            'uid' => 123,
            'event_type' => 'duration',
            'event_begin' => (int)$eventBegin->format('U'),
            'event_end' => (int)$tomorrow->format('U'),
            'recurring_end' => 0,
            'xth' => 31,
            'weekday' => 127,
            'each_weeks' => 0,
            'each_months' => 0,
            'exceptions' => [
                1 => [
                    'hidden' => 0,
                    'exception_type' => 'Info',
                    'exception_date' => (int)$exceptionDate->format('U'),
                    'show_anyway' => 0,
                ],
            ],
        ];

        $expectedDays = [];
        $expectedDays[$eventBegin->format('U')] = new DateTimeResult($eventBegin, false);
        $expectedDays[$tomorrow->format('U')] = new DateTimeResult($tomorrow, false);

        $subject = new DayGeneratorService(
            self::createStub(TimeService::class),
            new ExtConf(
                recurringFuture: 12,
            ),
            new DateTimeUtility(),
            GeneralUtility::makeInstance(EventDispatcher::class),
            self::createStub(Logger::class),
            $this->get(TcaSchemaFactory::class),
        );

        self::assertEquals(
            $expectedDays,
            $subject
                ->getDayGeneratorResultForEventRecord($eventRecord)
                ->getDateTimeResultStorageSorted()
                ->getArrayCopy(),
        );
    }

    #[Test]
    public function getDateTimeStorageForEventWithInvalidExceptionThrowsException(): void
    {
        $loggerMock = $this->createMock(Logger::class);
        $loggerMock
            ->expects(self::atLeastOnce())
            ->method('error')
            ->willReturnMap([
                [self::stringContains('Error occurred while building DateTime objects'), null],
                [self::stringContains('Type "Invalid value" is no valid exception type'), null],
            ]);

        $eventBegin = new \DateTimeImmutable('midnight');
        $tomorrow = $eventBegin->modify('tomorrow');
        $exceptionDate = new \DateTimeImmutable('+4 days midnight');

        $eventRecord = [
            'uid' => 123,
            'event_type' => 'duration',
            'event_begin' => (int)$eventBegin->format('U'),
            'event_end' => (int)$tomorrow->format('U'),
            'recurring_end' => 0,
            'xth' => 31,
            'weekday' => 127,
            'each_weeks' => 0,
            'each_months' => 0,
            'exceptions' => [
                1 => [
                    'hidden' => 0,
                    'exception_type' => 'Invalid value',
                    'exception_date' => (int)$exceptionDate->format('U'),
                    'show_anyway' => 0,
                ],
            ],
        ];

        $subject = new DayGeneratorService(
            self::createStub(TimeService::class),
            new ExtConf(
                recurringFuture: 12,
            ),
            new DateTimeUtility(),
            GeneralUtility::makeInstance(EventDispatcher::class),
            $loggerMock,
            $this->get(TcaSchemaFactory::class),
        );

        self::assertEquals(
            [],
            $subject
                ->getDayGeneratorResultForEventRecord($eventRecord)
                ->getDateTimeResultStorageSorted()
                ->getArrayCopy(),
        );
    }
}
