<?php

namespace Biigle\Tests\Jobs;

use Biigle\Enums\ExportType;
use Biigle\ExportFile;
use Biigle\Jobs\GenerateExportJob;
use Biigle\Notifications\ExportReady;
use Biigle\User;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use TestCase;

class GenerateExportJobTest extends TestCase
{
    public function testHandle()
    {
        Storage::fake('exports');
        Notification::fake();
        $user = User::factory()->create();
        $export = $this->createExport($user);

        (new GenerateExportJob($export))->handle();

        Storage::disk('exports')->assertExists("{$export->id}.zip");
        $this->assertNotNull($export->fresh()->ready_at);
        Notification::assertSentTo($user, ExportReady::class);
    }

    public function testHandleAlreadyReady()
    {
        Storage::fake('exports');
        Notification::fake();
        $export = $this->createExport(User::factory()->create(), now());

        (new GenerateExportJob($export))->handle();

        Storage::disk('exports')->assertMissing("{$export->id}.zip");
        Notification::assertNothingSent();
    }

    public function testHandleDeletedDuringGeneration()
    {
        Storage::fake('exports');
        Notification::fake();
        $export = $this->createExport(User::factory()->create());

        $deleting = new class extends ExportFile {
            protected $table = 'export_files';

            public function generate(): void
            {
                parent::generate();
                // Delete via query so the model's deleted event does not remove the
                // file, which simulates a deletion before the file was written.
                static::whereKey($this->id)->delete();
            }
        };
        $deleting->setRawAttributes($export->getAttributes(), true);
        $deleting->exists = true;

        (new GenerateExportJob($deleting))->handle();

        Storage::disk('exports')->assertMissing("{$export->id}.zip");
        $this->assertNull($export->fresh());
        Notification::assertNothingSent();
    }

    protected function createExport(User $user, $readyAt = null): ExportFile
    {
        $export = new ExportFile;
        $export->user()->associate($user);
        $export->type = ExportType::USERS;
        $export->entity_ids = [$user->id];
        $export->ready_at = $readyAt;
        $export->save();

        return $export;
    }
}
