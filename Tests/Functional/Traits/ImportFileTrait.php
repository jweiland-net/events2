<?php

declare(strict_types=1);

/*
 * This file is part of the package jweiland/events2.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

namespace JWeiland\Events2\Tests\Functional\Traits;

use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\ResourceStorage;
use TYPO3\CMS\Core\Resource\StorageRepository;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Provides the XML fixtures of the importer as files of a local FAL storage "fileadmin",
 * like an integrator uploads them for the import command.
 *
 * Since TYPO3 14 files of extensions can not be retrieved as FAL files anymore, if they are
 * not located in a public resource folder of the extension.
 */
trait ImportFileTrait
{
    private const IMPORT_FOLDER = 'event_import/';

    protected function getImportFile(string $fixtureFileName): File
    {
        $storage = $this->getImportStorage();
        $importFolderPath = Environment::getPublicPath() . '/fileadmin/' . self::IMPORT_FOLDER;
        GeneralUtility::mkdir_deep($importFolderPath);
        copy(
            __DIR__ . '/../Fixtures/XmlImport/' . $fixtureFileName,
            $importFolderPath . $fixtureFileName,
        );

        $file = $storage->getFile('/' . self::IMPORT_FOLDER . $fixtureFileName);
        if (!$file instanceof File) {
            throw new \RuntimeException('Import file ' . $fixtureFileName . ' could not be retrieved from FAL.', 1765800001);
        }

        return $file;
    }

    /**
     * Content of the file with messages, which the importer writes into the folder of the import file
     */
    protected function getImportMessages(): string
    {
        return (string)file_get_contents(
            Environment::getPublicPath() . '/fileadmin/' . self::IMPORT_FOLDER . 'Messages.txt',
        );
    }

    protected function removeImportMessages(): void
    {
        $messagesFile = Environment::getPublicPath() . '/fileadmin/' . self::IMPORT_FOLDER . 'Messages.txt';
        if (is_file($messagesFile)) {
            unlink($messagesFile);
        }
    }

    private function getImportStorage(): ResourceStorage
    {
        $storageRepository = GeneralUtility::makeInstance(StorageRepository::class);
        $storage = $storageRepository->getDefaultStorage();
        if ($storage instanceof ResourceStorage) {
            return $storage;
        }

        return $storageRepository->findByUid(
            $storageRepository->createLocalStorage('fileadmin', 'fileadmin/', 'relative', '', true),
        ) ?? throw new \RuntimeException('Storage fileadmin could not be created.', 1765800002);
    }
}
