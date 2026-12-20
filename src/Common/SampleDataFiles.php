<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Common;

use Xoops\ModuleTools\Internal\PathContainment;
use Xoops\ModuleTools\Internal\SampleDataStore;
use Xoops\ModuleTools\Internal\SampleFolders;
use Xoops\ModuleTools\Internal\SampleSets;

/** Fixture and upload files for module-owned sample data. */
final class SampleDataFiles
{
    /**
     * List the immediate YAML fixtures in a validated set directory, by table name.
     *
     * @return array<string, string>
     */
    public static function fixtures(string $directory): array
    {
        return SampleSets::fixtureFiles($directory);
    }

    /**
     * Validate a set's uploads and return source/destination pairs for the module's default upload folder.
     *
     * @return list<array{string, string}>
     */
    public static function uploadPairs(string $root, string $directory): array
    {
        return SampleDataStore::catalog($root)->uploadPairs($directory);
    }

    /**
     * Copy a set's uploads as webmaster, skipping the generated index guard.
     * A configured destination must be below XOOPS_UPLOAD_PATH. Call under the module's import lock.
     */
    public static function copyUploads(string $root, string $directory, ?string $destination = null): void
    {
        $pairs = self::uploadPairs($root, $directory);
        if ($pairs === []) {
            return;
        }

        if ($destination !== null) {
            if (
                !PathContainment::isSafePath($destination)
                || !FilesystemPath::isWithin($destination, XOOPS_UPLOAD_PATH)
                || PathContainment::isLink($destination)
                || realpath($destination) === realpath(XOOPS_UPLOAD_PATH)
            ) {
                throw new \RuntimeException('Unsafe upload destination.');
            }

            $pairs[0][1] = $destination;
        }

        if (SampleFolders::copy($pairs, required: true) !== []) {
            throw new \RuntimeException('Could not copy the sample uploads.');
        }
    }
}
