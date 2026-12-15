<?php

declare(strict_types=1);

/*
 * This file is part of the package jweiland/events2.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

namespace JWeiland\Events2\Tests\Functional\Configuration;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Schema\Field\FieldTypeInterface;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Functional test for the TCA of events2 with TYPO3 14
 */
class TcaTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = [
        'form',
        'reactions',
    ];

    protected array $testExtensionsToLoad = [
        'jweiland/events2',
    ];

    /**
     * @return array<string, array{string, string}>
     */
    public static function pluginDataProvider(): array
    {
        return [
            'list' => ['events2_list', 'Events.xml'],
            'show' => ['events2_show', 'Show.xml'],
            'management' => ['events2_management', 'Management.xml'],
            'calendar' => ['events2_calendar', 'Calendar.xml'],
            'search form' => ['events2_searchform', 'SearchForm.xml'],
            'search results' => ['events2_searchresults', 'SearchResults.xml'],
        ];
    }

    #[Test]
    #[DataProvider('pluginDataProvider')]
    public function pluginHasOwnFlexForm(string $cType, string $flexFormFile): void
    {
        self::assertSame(
            'FILE:EXT:events2/Configuration/FlexForms/' . $flexFormFile,
            $GLOBALS['TCA']['tt_content']['types'][$cType]['columnsOverrides']['pi_flexform']['config']['ds'],
        );
    }

    /**
     * @return array<string, array{string}>
     */
    public static function pluginTypeDataProvider(): array
    {
        return array_map(
            static fn(array $plugin): array => [$plugin[0]],
            self::pluginDataProvider(),
        );
    }

    #[Test]
    #[DataProvider('pluginTypeDataProvider')]
    public function pluginShowsFlexFormAndStoragePages(string $cType): void
    {
        $fields = array_map(
            static fn(string $field): string => GeneralUtility::trimExplode(';', $field)[0],
            GeneralUtility::trimExplode(',', $GLOBALS['TCA']['tt_content']['types'][$cType]['showitem'], true),
        );
        $positionOfFlexForm = array_search('pi_flexform', $fields, true);

        self::assertIsInt($positionOfFlexForm);
        self::assertSame('pages', $fields[$positionOfFlexForm + 1] ?? '');
    }

    /**
     * Fields, which were not part of "searchFields" before TYPO3 14
     *
     * @return array<string, array{string, string}>
     */
    public static function notSearchableFieldDataProvider(): array
    {
        return [
            'path segment of event' => ['tx_events2_domain_model_event', 'path_segment'],
            'recurring end of event' => ['tx_events2_domain_model_event', 'recurring_end'],
            'date of exception' => ['tx_events2_domain_model_exception', 'exception_date'],
            'link of link' => ['tx_events2_domain_model_link', 'link'],
            'street of location' => ['tx_events2_domain_model_location', 'street'],
            'house number of location' => ['tx_events2_domain_model_location', 'house_number'],
            'zip of location' => ['tx_events2_domain_model_location', 'zip'],
            'city of location' => ['tx_events2_domain_model_location', 'city'],
        ];
    }

    #[Test]
    #[DataProvider('notSearchableFieldDataProvider')]
    public function fieldIsNotSearchable(string $table, string $column): void
    {
        self::assertFalse($this->getField($table, $column)->isSearchable());
    }

    /**
     * Fields of "searchFields" before TYPO3 14
     *
     * @return array<string, array{string, string}>
     */
    public static function searchableFieldDataProvider(): array
    {
        return [
            'title of event' => ['tx_events2_domain_model_event', 'title'],
            'teaser of event' => ['tx_events2_domain_model_event', 'teaser'],
            'details of exception' => ['tx_events2_domain_model_exception', 'exception_details'],
            'title of holiday' => ['tx_events2_domain_model_holiday', 'title'],
            'title of link' => ['tx_events2_domain_model_link', 'title'],
            'location of location' => ['tx_events2_domain_model_location', 'location'],
            'organizer of organizer' => ['tx_events2_domain_model_organizer', 'organizer'],
        ];
    }

    #[Test]
    #[DataProvider('searchableFieldDataProvider')]
    public function fieldIsSearchable(string $table, string $column): void
    {
        self::assertTrue($this->getField($table, $column)->isSearchable());
    }

    private function getField(string $table, string $column): FieldTypeInterface
    {
        return $this->get(TcaSchemaFactory::class)->get($table)->getField($column);
    }
}
