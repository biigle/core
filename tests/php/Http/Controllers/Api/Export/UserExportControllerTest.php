<?php

namespace Biigle\Tests\Http\Controllers\Api\Export;

use ApiTestCase;
use Biigle\ExportFile;
use Biigle\Jobs\GenerateExportJob;
use Biigle\User;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use ZipArchive;

class UserExportControllerTest extends ApiTestCase
{
    public function testStoreAuthorization(): void
    {
        $this->doTestApiRoute('POST', '/api/v1/export/users');

        $this->beAdmin();
        $this->postJson('/api/v1/export/users', ['only' => [1]])
            ->assertStatus(403);
    }

    public function testStoreSelection(): void
    {
        $this->beGlobalAdmin();
        $included = User::factory()->create();
        $excluded = User::factory()->create();

        $this->postJson('/api/v1/export/users', ['only' => [$included->id]])
            ->assertStatus(201);

        $this->assertSame([$included->id], ExportFile::firstOrFail()->entity_ids);
        $this->assertNotContains($excluded->id, ExportFile::firstOrFail()->entity_ids);
    }

    public function testStoreAndGenerate(): void
    {
        Queue::fake();
        Notification::fake();
        Storage::fake('exports');
        $this->beGlobalAdmin();
        $this->user();
        $ids = User::pluck('id')->all();

        $this->postJson('/api/v1/export/users', ['except' => []])
            ->assertStatus(201)
            ->assertJson(['type' => 3, 'entity_ids' => $ids, 'ready_at' => null]);

        $export = ExportFile::firstOrFail();
        Queue::assertPushed(GenerateExportJob::class);
        (new GenerateExportJob($export))->handle();

        Storage::disk('exports')->assertExists("{$export->id}.zip");
        $zip = new ZipArchive;
        $zip->open(Storage::disk('exports')->path("{$export->id}.zip"));
        $exportedIds = array_column(json_decode($zip->getFromName('users.json'), true), 'id');
        sort($exportedIds);
        sort($ids);
        $this->assertSame($ids, $exportedIds);
        $zip->close();
    }
}
