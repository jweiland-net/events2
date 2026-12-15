<?php

declare(strict_types=1);

/*
 * This file is part of the package jweiland/events2.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

namespace JWeiland\Events2\Domain\Finisher;

use JWeiland\Events2\Converter\RteContentConverter;
use JWeiland\Events2\Domain\Repository\UserRepository;
use JWeiland\Events2\Helper\PathSegmentHelper;
use JWeiland\Events2\Service\DayRelationService;
use JWeiland\Events2\Service\ManagementAccessService;
use JWeiland\Events2\Service\RichTextService;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Domain\Model\FileReference;
use TYPO3\CMS\Form\Domain\Finishers\AbstractFinisher;
use TYPO3\CMS\Form\Domain\Finishers\Exception\FinisherException;
use TYPO3\CMS\Form\Domain\Model\FormElements\FormElementInterface;

/**
 * Finisher to save form values as event record incl. related records like time and images
 * Currently, needed by EXT:form to store new event records in FE
 */
class SaveEventFinisher extends AbstractFinisher
{
    /**
     * @var array
     */
    protected $defaultOptions = [
        'pid' => 'tx_formtools_requests',
    ];

    public function __construct(
        protected readonly ConnectionPool $connectionPool,
        protected readonly PathSegmentHelper $pathSegmentHelper,
        protected readonly DayRelationService $dayRelationService,
        protected readonly RteContentConverter $rteContentConverter = new RteContentConverter(),
        protected readonly ?RichTextService $richTextService = null,
        protected readonly ?ManagementAccessService $managementAccessService = null,
    ) {}

    /**
     * Executes this finisher
     *
     * @throws FinisherException
     * @see AbstractFinisher::execute()
     */
    protected function executeInternal(): void
    {
        $this->throwExceptionIfAccessIsDenied();

        $options = [];
        if (isset($this->options['table'])) {
            $options[] = $this->options;
        } else {
            $options = $this->options;
        }

        foreach ($options as $optionKey => $option) {
            $this->options = $option;
            $this->process($optionKey);
        }
    }

    /**
     * The ManagementController already restricts the access to the form.
     * As the form definition could be used in other places (e.g. a form
     * content element), the rules of ManagementAccessService are checked
     * again before anything is stored.
     *
     * @throws FinisherException
     */
    protected function throwExceptionIfAccessIsDenied(): void
    {
        if ($this->getManagementAccessService()->getDenialReason($this->finisherContext->getRequest()) === '') {
            return;
        }

        $this->finisherContext->cancel();

        throw new FinisherException(
            'The current user is not allowed to create or edit events in frontend.',
            1762950001,
        );
    }

    protected function getManagementAccessService(): ManagementAccessService
    {
        return $this->managementAccessService ?? GeneralUtility::makeInstance(ManagementAccessService::class);
    }

    /**
     * Perform the current database operation
     *
     * @throws FinisherException
     */
    protected function process(int $iterationCount): void
    {
        $this->throwExceptionOnInconsistentConfiguration();

        $table = $this->parseOption('table');
        $table = is_string($table) ? $table : '';
        $elementsConfiguration = $this->parseOption('elements');
        $elementsConfiguration = is_array($elementsConfiguration) ? $elementsConfiguration : [];
        $databaseColumnMappingsConfiguration = $this->parseOption('databaseColumnMappings');

        $databaseData = [];
        foreach ($databaseColumnMappingsConfiguration as $databaseColumnName => $databaseColumnConfiguration) {
            $value = $this->parseOption('databaseColumnMappings.' . $databaseColumnName . '.value');
            if (
                empty($value)
                && ($databaseColumnConfiguration['skipIfValueIsEmpty'] ?? false) === true
            ) {
                continue;
            }

            $databaseData[$databaseColumnName] = $value;
        }

        $databaseData = $this->prepareData($elementsConfiguration, $databaseData);

        if ($table === 'tx_events2_domain_model_link') {
            foreach ($elementsConfiguration as $elementIdentifier => $elementConfiguration) {
                if ($elementConfiguration['mapOnDatabaseColumn'] !== 'link') {
                    continue;
                }
                $databaseData = $this->processLinkTable($databaseData, $elementIdentifier, $iterationCount);
            }
        } elseif ($table === 'tx_events2_domain_model_event') {
            $this->processEventTable($iterationCount);
            $databaseData = $this->addPathSegmentToEvent($databaseData);
        } elseif ($table === 'sys_category_record_mm') {
            $databaseData = $this->saveDataForCategories($databaseData, $table, $iterationCount);
        } elseif ($table === 'tx_events2_event_organizer_mm' && ($databaseData['uid_local'] ?? false)) {
            $databaseData = $this->saveDataForOrganizers($databaseData, $table, $iterationCount);
        } elseif ($table === 'sys_file_reference') {
            foreach ($elementsConfiguration as $elementIdentifier => $elementConfiguration) {
                if ($elementConfiguration['mapOnDatabaseColumn'] !== 'uid_local') {
                    continue;
                }
                $databaseData = $this->processSysFileReferenceTable($databaseData);
            }
        } elseif ($table === 'tx_events2_domain_model_time') {
            $elementIdentifier = $this->getIdentifierForColum($elementsConfiguration, 'time_begin');
            $databaseData = $this->processTimeTable($databaseData, $elementIdentifier, $iterationCount);
        }

        $this->saveToDatabase($databaseData, $table, $iterationCount);
    }

    protected function processLinkTable(
        array $databaseData,
        string $identifier,
        int $iterationCount,
    ): array {
        $uid = $this->getElementDefaultValueByIdentifier($identifier);

        $this->finisherContext->getFinisherVariableProvider()->add(
            $this->shortFinisherIdentifier,
            'insertedUids.' . $iterationCount,
            $uid,
        );

        if (!isset($databaseData['link']) || $databaseData['link'] === '') {
            if ($uid > 0) {
                $this->deleteRecord('tx_events2_domain_model_link', $uid);
            }

            // Return empty array to prevent saving again in saveToDatabase()
            $databaseData = [];
        } elseif ($uid > 0) {
            $this->options['mode'] = 'update';
            $this->options['whereClause'] = [
                'uid' => $uid,
            ];
        }

        return $databaseData;
    }

    protected function processEventTable(int $iterationCount): void
    {
        $uid = $this->getEventUidToUpdate();
        $this->addEventToFinisherVariables($uid);

        $this->finisherContext->getFinisherVariableProvider()->add(
            $this->shortFinisherIdentifier,
            'insertedUids.' . $iterationCount,
            $uid,
        );

        if ($uid > 0) {
            $this->options['mode'] = 'update';
            $this->options['whereClause'] = [
                'uid' => $uid,
            ];
        }
    }

    /**
     * The mail of the EmailToReceiver finisher needs the UID of the event
     * and the "moderationToken" of its signed links. Options of other
     * finishers are not accessible there: https://forge.typo3.org/issues/98241
     */
    protected function addEventToFinisherVariables(int $eventUid): void
    {
        $finisherVariableProvider = $this->finisherContext->getFinisherVariableProvider();
        $finisherVariableProvider->add(
            $this->shortFinisherIdentifier,
            'insertedUids.tx_events2_domain_model_event',
            $eventUid,
        );
        $finisherVariableProvider->add(
            $this->shortFinisherIdentifier,
            'moderationToken',
            $eventUid > 0 ? $this->getManagementAccessService()->generateModerationToken($eventUid) : '',
        );
    }

    /**
     * Like the DataHandler: a new event gets its path segment before the
     * INSERT. An edited event keeps its path segment, only an empty path
     * segment will be filled.
     */
    protected function addPathSegmentToEvent(array $databaseData): array
    {
        $storedEventRecord = [];
        if ($this->options['mode'] === 'update') {
            $storedEventRecord = $this->getStoredEventRecord($this->getEventUidToUpdate());
            if ($storedEventRecord === []) {
                return $databaseData;
            }
        }

        $eventRecord = array_replace($storedEventRecord, $databaseData);
        if (trim((string)($eventRecord['path_segment'] ?? '')) !== '') {
            return $databaseData;
        }

        $databaseData['path_segment'] = $this->pathSegmentHelper->generatePathSegment($eventRecord);

        return $databaseData;
    }

    /**
     * The edited event may be hidden. Only deleted events are ignored.
     */
    protected function getStoredEventRecord(int $eventUid): array
    {
        if ($eventUid === 0) {
            return [];
        }

        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('tx_events2_domain_model_event');
        $queryBuilder->getRestrictions()->removeAll()->add(new DeletedRestriction());

        $eventRecord = $queryBuilder
            ->select('*')
            ->from('tx_events2_domain_model_event')
            ->where(
                $queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($eventUid, Connection::PARAM_INT)),
            )
            ->executeQuery()
            ->fetchAssociative();

        return is_array($eventRecord) ? $eventRecord : [];
    }

    protected function processSysFileReferenceTable(
        array $databaseData,
    ): array {
        $sysFileUid = $databaseData['uid_local'] ?? 0;

        // Delete previously stored file references
        $this->getConnectionForTable('sys_file_reference')->delete(
            'sys_file_reference',
            [
                'uid_local' => $sysFileUid,
                'uid_foreign' => (int)($databaseData['uid_foreign'] ?? 0),
                'tablenames' => 'tx_events2_domain_model_event',
                'fieldname' => 'images',
            ],
        );

        return $sysFileUid ? $databaseData : [];
    }

    protected function processTimeTable(
        array $databaseData,
        string $identifier,
        int $iterationCount,
    ): array {
        $uid = $this->getElementDefaultValueByIdentifier($identifier);

        $this->finisherContext->getFinisherVariableProvider()->add(
            $this->shortFinisherIdentifier,
            'insertedUids.' . $iterationCount,
            0,
        );

        if (!isset($databaseData['time_begin']) || $databaseData['time_begin'] === '') {
            if ($uid > 0) {
                $this->deleteRecord('tx_events2_domain_model_time', $uid);
            }

            // Return empty array to prevent saving again in saveToDatabase()
            $databaseData = [];
        } elseif ($uid > 0) {
            $this->options['mode'] = 'update';
            $this->options['whereClause'] = [
                'uid' => $uid,
            ];
        }

        return $databaseData;
    }

    protected function deleteRecord(string $table, int $uid): void
    {
        $this->getConnectionForTable($table)->delete(
            $table,
            [
                'uid' => $uid,
            ],
        );
    }

    protected function getIdentifierForColum(array $elementsConfiguration, string $column): string
    {
        foreach ($elementsConfiguration as $elementIdentifier => $elementConfiguration) {
            if ($elementConfiguration['mapOnDatabaseColumn'] === $column) {
                return $elementIdentifier;
            }
        }

        return '';
    }

    protected function prepareData(array $elementsConfiguration, array $databaseData): array
    {
        foreach ($this->getFormValues() as $elementIdentifier => $elementValue) {
            if (
                ($elementValue === null || $elementValue === '')
                && isset($elementsConfiguration[$elementIdentifier]['skipIfValueIsEmpty'])
                && $elementsConfiguration[$elementIdentifier]['skipIfValueIsEmpty'] === true
            ) {
                continue;
            }

            $element = $this->getElementByIdentifier($elementIdentifier);
            if (
                !isset($elementsConfiguration[$elementIdentifier]['mapOnDatabaseColumn'])
                || !$element instanceof FormElementInterface
            ) {
                continue;
            }

            if ($elementValue instanceof FileReference) {
                $elementValue = $elementValue->getOriginalResource()->getProperty('uid_local');
            } elseif ($elementsConfiguration[$elementIdentifier]['useBinary'] ?? false) {
                $elementValue = (int)array_sum(array_map('intval', $elementValue));
            } elseif (is_array($elementValue)) {
                $elementValue = implode(',', $elementValue);
            } elseif ($elementValue instanceof \DateTimeInterface) {
                $format = $elementsConfiguration[$elementIdentifier]['dateFormat'] ?? 'U';
                $elementValue = $elementValue->format($format);
            } elseif ($elementsConfiguration[$elementIdentifier]['convertPlainTextToHtml'] ?? false) {
                $elementValue = $this->convertPlainTextToHtml((string)$elementValue);
            } elseif ($elementsConfiguration[$elementIdentifier]['normalizePlainText'] ?? false) {
                $elementValue = $this->rteContentConverter->normalizePlainText((string)$elementValue);
            } elseif ($elementsConfiguration[$elementIdentifier]['sanitizeRichText'] ?? false) {
                $elementValue = $this->prepareRichText(
                    (string)$elementValue,
                    (string)$elementsConfiguration[$elementIdentifier]['mapOnDatabaseColumn'],
                    (int)($databaseData['pid'] ?? 0),
                );
            }

            $databaseData[$elementsConfiguration[$elementIdentifier]['mapOnDatabaseColumn']] = $elementValue;
        }

        return $databaseData;
    }

    /**
     * Stores the plain text of the frontend form like the backend RTE does
     *
     * @see RteContentConverter::convertPlainTextToHtml()
     */
    protected function convertPlainTextToHtml(string $plainText): string
    {
        return $this->rteContentConverter->convertPlainTextToHtml($plainText);
    }

    /**
     * The UID of the event to edit is part of the URI of the form. It is
     * the same UID, which was checked in throwExceptionIfAccessIsDenied().
     */
    protected function getEventUidToUpdate(): int
    {
        return $this->getManagementAccessService()->getEventUid($this->finisherContext->getRequest());
    }

    /**
     * Sanitizes the value of a rich text element for the column of the current table
     */
    protected function prepareRichText(string $value, string $column, int $pid): string
    {
        $table = $this->parseOption('table');
        $table = is_string($table) ? $table : '';

        return $this->getRichTextService()->prepareForPersistence(
            $value,
            $table,
            $column,
            $this->getRecordUidToUpdate($table),
            $pid,
        );
    }

    /**
     * The event to edit is part of the URI of the form. Other tables are
     * updated with the "uid" of their "whereClause".
     */
    protected function getRecordUidToUpdate(string $table): int
    {
        if ($table === 'tx_events2_domain_model_event') {
            return $this->getEventUidToUpdate();
        }

        if (($this->options['mode'] ?? '') !== 'update' || !isset($this->options['whereClause']['uid'])) {
            return 0;
        }

        return (int)$this->parseOption('whereClause.uid');
    }

    protected function getRichTextService(): RichTextService
    {
        return $this->richTextService ?? GeneralUtility::makeInstance(RichTextService::class);
    }

    protected function saveDataForCategories(array $databaseData, string $table, int $iterationCount): array
    {
        // Delete previously stored categories
        $this->getConnectionForTable($table)->delete(
            $table,
            [
                'uid_foreign' => $databaseData['uid_foreign'],
            ],
        );

        // Store new category relations
        $sorting = 0;
        $categories = $databaseData['categories'];
        unset($databaseData['categories']);
        foreach (GeneralUtility::intExplode(',', $categories, true) as $categoryUid) {
            $databaseData['uid_local'] = $categoryUid;
            $databaseData['sorting_foreign'] = $sorting;
            $sorting++;

            $this->saveToDatabase($databaseData, $table, $iterationCount);
        }

        // Update count in event table
        $this->getConnectionForTable('tx_events2_domain_model_event')->update(
            'tx_events2_domain_model_event',
            [
                'categories' => $sorting,
            ],
            [
                'uid' => $databaseData['uid_foreign'],
            ],
        );

        // Return empty array to prevent saving again in saveToDatabase()
        return [];
    }

    /**
     * The organizers of an edited event are kept. Else a backend
     * administrator without organizer would remove the owner of the event.
     */
    protected function saveDataForOrganizers(array $databaseData, string $table, int $iterationCount): array
    {
        if ($this->getEventUidToUpdate() > 0) {
            return [];
        }

        // Delete previously stored organizers
        $this->getConnectionForTable($table)->delete(
            $table,
            [
                'uid_local' => $databaseData['uid_local'],
            ],
        );

        // Store new organizers relations
        $sorting = 0;
        $organizers = $databaseData['organizers'];
        unset($databaseData['organizers']);
        foreach (GeneralUtility::intExplode(',', $organizers, true) as $organizerUid) {
            $databaseData['uid_foreign'] = $organizerUid;
            $databaseData['sorting_foreign'] = $sorting;
            $sorting++;

            $this->saveToDatabase($databaseData, $table, $iterationCount);
        }

        // Update count in event table
        $this->getConnectionForTable('tx_events2_domain_model_event')->update(
            'tx_events2_domain_model_event',
            [
                'organizers' => $sorting,
            ],
            [
                'uid' => $databaseData['uid_local'],
            ],
        );

        // Return empty array to prevent saving again in saveToDatabase()
        return [];
    }

    /**
     * Save or insert the values from $databaseData into the table $table
     */
    protected function saveToDatabase(array $databaseData, string $table, int $iterationCount): void
    {
        if ($databaseData === []) {
            return;
        }

        if ($this->options['mode'] === 'update') {
            $whereClause = $this->options['whereClause'];
            foreach ($whereClause as $columnName => $columnValue) {
                $whereClause[$columnName] = $this->parseOption('whereClause.' . $columnName);
            }
            $this->getConnectionForTable($table)->update(
                $table,
                $databaseData,
                $whereClause,
            );
        } else {
            $databaseConnection = $this->getConnectionForTable($table);
            $databaseConnection->insert($table, $databaseData);
            try {
                $lastInsertId = (int)$databaseConnection->lastInsertId();
            } catch (\Exception $e) {
                // Newer doctrine/dbal packages are stricter and throw an exception,
                // if a table does not have an AUTO_INCREMENT column like MM tables.
                $lastInsertId = 0;
            }
            $this->finisherContext->getFinisherVariableProvider()->add(
                $this->shortFinisherIdentifier,
                'insertedUids.' . $iterationCount,
                $lastInsertId,
            );

            if ($table === 'tx_events2_domain_model_event') {
                $this->addEventToFinisherVariables($lastInsertId);
            }
        }

        // Create day records while insert/update the event
        if (
            $table === 'tx_events2_domain_model_event'
            && $eventUid = (int)($lastInsertId ?? $this->options['whereClause']['uid'] ?? 0)
        ) {
            $this->dayRelationService->createDayRelations($eventUid);
        }
    }

    /**
     * Read the option called $optionName from $this->options, and parse {...}
     * as object accessors.
     *
     * Then translate the value.
     *
     * If $optionName was not found, the corresponding default option is returned (from $this->defaultOptions)
     */
    protected function parseOption(string $optionName): string|array|int|null
    {
        $optionValue = parent::parseOption($optionName);

        if (!is_string($optionValue)) {
            return $optionValue;
        }

        if (preg_match('/^{([^}]+)}$/', $optionValue, $matches)) {
            if ($matches[1] === '__currentWeekday') {
                $currentDate = new \DateTime('now');
                return strtolower($currentDate->format('l'));
            }

            if ($matches[1] === '__currentOrganizer') {
                return GeneralUtility::makeInstance(UserRepository::class)
                    ->getFieldFromUser('tx_events2_organizer');
            }
        }

        return $optionValue;
    }

    /**
     * Throws an exception if some inconsistent configuration
     * are detected.
     *
     * @throws FinisherException
     */
    protected function throwExceptionOnInconsistentConfiguration(): void
    {
        if (
            $this->options['mode'] === 'update'
            && empty($this->options['whereClause'])
        ) {
            throw new FinisherException(
                'An empty option "whereClause" is not allowed in update mode.',
                1480469086,
            );
        }
    }

    protected function getFormValues(): array
    {
        return $this->finisherContext->getFormValues();
    }

    /**
     * In PrefillForEditUsageEventListener I store the UIDs of the related tables as default values in FormDefinition.
     * Please use this method for related records, only! That's why I declared return value as "int".
     */
    protected function getElementDefaultValueByIdentifier(string $identifier): int
    {
        return (int)($this->finisherContext
            ->getFormRuntime()
            ->getFormDefinition()
            ->getElementDefaultValueByIdentifier('events2-' . $identifier . '-uid') ?? 0);
    }

    protected function getElementByIdentifier(string $elementIdentifier): ?FormElementInterface
    {
        return $this
            ->finisherContext
            ->getFormRuntime()
            ->getFormDefinition()
            ->getElementByIdentifier($elementIdentifier);
    }

    protected function getConnectionForTable(string $table): Connection
    {
        return $this->connectionPool->getConnectionForTable($table);
    }
}
