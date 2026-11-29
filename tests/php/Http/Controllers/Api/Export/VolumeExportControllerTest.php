<?php

namespace Biigle\Tests\Http\Controllers\Api\Export;

use ApiTestCase;
use Biigle\ExportFile;
use Biigle\Jobs\GenerateExportJob;
use Biigle\Tests\VolumeTest;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Queue;
use ZipArchive;

class VolumeExportControllerTest extends ApiTestCase
{
    public function testStoreAuthorization()
    {
        $this->doTestApiRoute('POST', '/api/v1/export/volumes');

        $this->beAdmin();
        $this->postJson('/api/v1/export/volumes', ['only' => [1]])
            ->assertStatus(403);
    }

    public function testStoreAndGenerate(): void
    {
        Queue::fake();
        Notification::fake();
        Storage::fake('exports');
        $volume = VolumeTest::create();
        $this->beGlobalAdmin();

        $this->postJson('/api/v1/export/volumes', ['only' => [$volume->id]])
            ->assertStatus(201)
            ->assertJson(['type' => 1, 'entity_ids' => [$volume->id], 'ready_at' => null]);

        $export = ExportFile::firstOrFail();
        Queue::assertPushed(GenerateExportJob::class);
        (new GenerateExportJob($export))->handle();

        Storage::disk('exports')->assertExists("{$export->id}.zip");
        $zip = new ZipArchive;
        $zip->open(Storage::disk('exports')->path("{$export->id}.zip"));
        $this->assertSame([$volume->id], array_column(json_decode($zip->getFromName('volumes.json'), true), 'id'));
        $zip->close();
    }

    public function testStorePersistsRequest()
    {
        $volume = VolumeTest::create();
        VolumeTest::create();
        $user = $this->globalAdmin();
        $this->be($user);

        $this->postJson('/api/v1/export/volumes', [
            'description' => 'For migration',
            'only' => [$volume->id],
        ])
            ->assertStatus(201)
            ->assertJson([
                'user_id' => $user->id,
                'description' => 'For migration',
                'entity_ids' => [$volume->id],
                'ready_at' => null,
            ])
            ->assertJsonMissingPath('user');

        $export = ExportFile::firstOrFail();
        $this->assertSame($user->id, $export->user_id);
        $this->assertSame('For migration', $export->description);
        $this->assertSame([$volume->id], $export->entity_ids);
        $this->assertNull($export->ready_at);
    }

    public function testStorePersistsExceptSelection()
    {
        $excluded = VolumeTest::create();
        $included = VolumeTest::create();
        $this->beGlobalAdmin();

        $this->postJson('/api/v1/export/volumes', [
            'except' => (string) $excluded->id,
        ])->assertStatus(201);

        $this->assertSame([$included->id], ExportFile::firstOrFail()->entity_ids);
    }

    public function testStoreEmptyExceptSelection()
    {
        $first = VolumeTest::create();
        $second = VolumeTest::create();
        $this->beGlobalAdmin();

        $this->postJson('/api/v1/export/volumes', ['except' => []])
            ->assertStatus(201);

        $this->assertEqualsCanonicalizing(
            [$first->id, $second->id],
            ExportFile::firstOrFail()->entity_ids
        );
    }

    public function testStoreQueuesGeneration()
    {
        config(['sync.generate_export_queue' => 'myqueue']);
        $volume = VolumeTest::create();
        $this->beGlobalAdmin();

        $response = $this->postJson('/api/v1/export/volumes', [
            'only' => [$volume->id],
        ])->assertStatus(201);

        Queue::assertPushedOn('myqueue', function (GenerateExportJob $job) use ($response) {
            $response->assertJson(['id' => $job->export->id]);

            return true;
        });
    }

    public function testStoreRejectsLongDescription()
    {
        $this->beGlobalAdmin();

        $this->postJson('/api/v1/export/volumes', [
            'description' => str_repeat('a', 256),
            'only' => [1],
        ])->assertStatus(422);

        $this->assertDatabaseCount('export_files', 0);
    }

    public function testStoreAllowsNoDescription()
    {
        $volume = VolumeTest::create();
        $this->beGlobalAdmin();

        $this->postJson('/api/v1/export/volumes', [
            'only' => [$volume->id],
        ])
            ->assertStatus(201)
            ->assertJson(['description' => null]);

        $this->assertNull(ExportFile::firstOrFail()->description);
    }

    public function testStoreValidatesSelection()
    {
        $this->beGlobalAdmin();

        $this->postJson('/api/v1/export/volumes')->assertStatus(422);
        $this->postJson('/api/v1/export/volumes', ['only' => [1], 'except' => [1]])
            ->assertStatus(422);
        $this->postJson('/api/v1/export/volumes', ['only' => ','])->assertStatus(422);
        $this->postJson('/api/v1/export/volumes', ['only' => 'abc'])->assertStatus(422);
        $this->postJson('/api/v1/export/volumes', ['only' => 0])->assertStatus(422);
        $this->postJson('/api/v1/export/volumes', ['except' => ','])->assertStatus(422);
        $this->postJson('/api/v1/export/volumes', ['except' => 'abc'])->assertStatus(422);
        $this->postJson('/api/v1/export/volumes', ['except' => 0])->assertStatus(422);

        $this->assertDatabaseCount('export_files', 0);
        Queue::assertNothingPushed();
    }

    public function testStoreIsAllowed()
    {
        config(['sync.allowed_exports' => ['labelTrees', 'users']]);
        $this->beGlobalAdmin();

        $this->postJson('/api/v1/export/volumes', ['only' => [1]])
            ->assertStatus(404);

        $this->assertDatabaseCount('export_files', 0);
    }

    public function testStoreRejectsUnknownType()
    {
        $this->beGlobalAdmin();

        $this->postJson('/api/v1/export/unknown', ['only' => [1]])
            ->assertStatus(404);

        $this->assertDatabaseCount('export_files', 0);
    }

    public function testGetDoesNotCreateExport()
    {
        $this->beGlobalAdmin();

        $this->getJson('/api/v1/export/volumes?only=1')
            ->assertStatus(405);

        $this->assertDatabaseCount('export_files', 0);
        Queue::assertNothingPushed();
    }
}
