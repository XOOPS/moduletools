<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Common;

use Xoops\ModuleTools\Internal\SampleDataStore;
use Xoops\ModuleTools\Internal\SampleSetForm;
use Xoops\ModuleTools\Internal\SampleSets;

/** Verify actions from the standard sample-data selector in a custom module handler. */
final readonly class SampleDataSelection
{
    private SampleSets $catalog;
    private SampleSetForm $form;

    /** Use the module's testdata directory, dirname and the current XOOPS security service. */
    public function __construct(string $root, string $module, object $security)
    {
        $this->catalog = SampleDataStore::catalog($root);
        $this->form = new SampleSetForm($module, $security);
    }

    /**
     * Consume the selector token for an action such as a module-specific export.
     *
     * @param array<string, mixed> $post
     */
    public function authorize(array $post): void
    {
        $this->form->authorize($post);
    }

    /**
     * Resolve a set and validate its fixtures and uploads. Call after checking permission,
     * inside the same module lock as the import. For a selector POST use confirmImport().
     */
    public function importDirectory(string $id): string
    {
        $set = $this->catalog->resolve($id);
        $this->catalog->importFingerprint($set);

        return $set['path'];
    }

    /**
     * Consume the confirmation token bound to the set, version and contents, then return its path.
     * Call after checking permission, inside the same module lock as the import.
     *
     * @param array<string, mixed> $post
     */
    public function confirmImport(string $id, string $version, array $post): string
    {
        if (!isset($post['confirm'])) {
            throw new \RuntimeException('Sample import confirmation is required.');
        }

        $this->form->confirm($this->catalog, $id, 'import', $version, $post);

        return $this->catalog->resolve($id)['path'];
    }
}
