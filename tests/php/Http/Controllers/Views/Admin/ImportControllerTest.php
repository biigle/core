<?php

namespace Biigle\Tests\Http\Controllers\Views\Admin;

use ApiTestCase;
use Biigle\Services\Export\LabelTreeExport;
use Biigle\Services\Export\UserExport;
use Biigle\Services\Export\VolumeExport;
use Biigle\Services\Import\ArchiveManager;
use Biigle\Tests\LabelTreeTest;
use Illuminate\Http\UploadedFile;
use Storage;

class ImportControllerTest extends ApiTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        config(['sync.import_storage_disk' => 'test']);
        Storage::fake('test');
    }

    public function testIndex()
    {
        $this->beAdmin();
        $this->get('admin/import')->assertStatus(403);

        $this->beGlobalAdmin();
        $this->get('admin/import')->assertStatus(200);
        $this->get('admin')->assertSee('Import');
    }

    public function testShowUserImport()
    {
        $this->beAdmin();
        $this->get('admin/import/abc123')->assertStatus(403);

        $this->beGlobalAdmin();
        $this->get('admin/import/abc123')->assertStatus(404);

        $export = new UserExport([]);
        $path = $export->getArchive();
        $file = new UploadedFile($path, 'biigle_user_export.zip', 'application/zip', null, true);
        $manager = new ArchiveManager;
        $token = $manager->store($file);

        $this->get("admin/import/{$token}")
            ->assertStatus(200)
            ->assertViewIs('import.showUser');
    }

    public function testShowLabelTreeImport()
    {
        $this->beAdmin();
        $this->get('admin/import/abc123')->assertStatus(403);

        $this->beGlobalAdmin();
        $this->get('admin/import/abc123')->assertStatus(404);

        $export = new LabelTreeExport([]);
        $path = $export->getArchive();
        $file = new UploadedFile($path, 'biigle_label_tree_export.zip', 'application/zip', null, true);
        $manager = new ArchiveManager;
        $token = $manager->store($file);

        $this->get("admin/import/{$token}")
            ->assertStatus(200)
            ->assertViewIs('import.showLabelTree');
    }

    /**
     * Candidate label trees expose the reusable icon picker in the import list.
     */
    public function testShowLabelTreeImportWithIconPicker()
    {
        $tree = LabelTreeTest::create();
        $export = new LabelTreeExport([$tree->id]);
        $path = $export->getArchive();
        $tree->delete();
        $file = new UploadedFile($path, 'biigle_label_tree_export.zip', 'application/zip', null, true);
        $manager = new ArchiveManager;
        $token = $manager->store($file);

        $this->beGlobalAdmin();
        $this->get("admin/import/{$token}")
            ->assertStatus(200)
            ->assertViewIs('import.showLabelTree')
            ->assertSee('label-tree-icon-picker');
    }

    public function testShowVolumeImport()
    {
        $this->beAdmin();
        $this->get('admin/import/abc123')->assertStatus(403);

        $this->beGlobalAdmin();
        $this->get('admin/import/abc123')->assertStatus(404);

        $export = new VolumeExport([]);
        $path = $export->getArchive();
        $file = new UploadedFile($path, 'biigle_volume_export.zip', 'application/zip', null, true);
        $manager = new ArchiveManager;
        $token = $manager->store($file);

        $this->get("admin/import/{$token}")
            ->assertStatus(200)
            ->assertViewIs('import.showVolume');
    }
}
