<?php

namespace Biigle\Tests\Http\Controllers\Api\Export;

use ApiTestCase;
use Biigle\Enums\ExportType;
use Biigle\ExportFile;
use Biigle\Jobs\GenerateExportJob;
use Biigle\Tests\LabelTreeTest;
use Biigle\Tests\UserTest;
use Biigle\Tests\VolumeTest;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use ZipArchive;

class ExportControllerTest extends ApiTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Storage::fake('exports');
    }

    public static function typeProvider(): array
    {
        return [
            'volumes' => ['volumes'],
            'label trees' => ['label-trees'],
            'users' => ['users'],
        ];
    }

    public function testStoreAuthorization()
    {
        $this->doTestApiRoute('POST', '/api/v1/export/volumes');

        $this->beAdmin();
        $this->postJson('/api/v1/export/volumes', ['only' => [1]])
            ->assertStatus(403);

        $this->assertDatabaseCount('export_files', 0);
    }

    #[DataProvider('typeProvider')]
    public function testStoreAndGenerate(string $type)
    {
        $id = $this->createEntity($type);
        $this->createEntity($type);
        $this->beGlobalAdmin();

        $this->postJson("/api/v1/export/{$type}", ['only' => [$id]])
            ->assertStatus(201)
            ->assertJson([
                'type' => ExportType::fromRoute($type)->value,
                'entity_ids' => [$id],
                'ready_at' => null,
            ]);

        Queue::assertPushed(GenerateExportJob::class);
        $zip = $this->generateAndOpenArchive();
        $this->assertSame([$id], $this->getExportedIds($zip, $type));
        foreach ($this->getOtherArchiveFiles($type) as $otherFile) {
            $this->assertNotFalse($zip->getFromName($otherFile), "Missing {$otherFile}.");
        }
        $zip->close();
    }

    #[DataProvider('typeProvider')]
    public function testStoreExcept(string $type)
    {
        $excluded = $this->createEntity($type);
        $this->createEntity($type);
        $this->beGlobalAdmin();

        $this->postJson("/api/v1/export/{$type}", ['except' => [$excluded]])
            ->assertStatus(201);

        $expect = $this->getAllIdsExcept($type, $excluded);
        $this->assertEqualsCanonicalizing($expect, ExportFile::firstOrFail()->entity_ids);

        $zip = $this->generateAndOpenArchive();
        $this->assertEqualsCanonicalizing($expect, $this->getExportedIds($zip, $type));
        $zip->close();
    }

    #[DataProvider('typeProvider')]
    public function testStoreIsAllowed(string $type)
    {
        $configName = ExportType::fromRoute($type)->configName();
        $allowed = array_values(array_diff(['volumes', 'labelTrees', 'users'], [$configName]));
        config(['sync.allowed_exports' => $allowed]);
        $this->beGlobalAdmin();

        $this->postJson("/api/v1/export/{$type}", ['only' => [1]])
            ->assertStatus(404);

        $this->assertDatabaseCount('export_files', 0);
    }

    public function testStoreOnlyString()
    {
        $first = VolumeTest::create();
        $second = VolumeTest::create();
        VolumeTest::create();
        $this->beGlobalAdmin();

        $this->postJson('/api/v1/export/volumes', ['only' => "{$first->id},{$second->id}"])
            ->assertStatus(201);

        $this->assertEqualsCanonicalizing(
            [$first->id, $second->id],
            ExportFile::firstOrFail()->entity_ids
        );
    }

    public function testStoreExceptString()
    {
        $excluded = VolumeTest::create();
        VolumeTest::create();
        $this->beGlobalAdmin();

        $this->postJson('/api/v1/export/volumes', ['except' => (string) $excluded->id])
            ->assertStatus(201);

        $this->assertEqualsCanonicalizing(
            $this->getAllIdsExcept('volumes', $excluded->id),
            ExportFile::firstOrFail()->entity_ids
        );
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

    protected function createEntity(string $type): int
    {
        return match ($type) {
            'volumes' => VolumeTest::create()->id,
            'label-trees' => LabelTreeTest::create()->id,
            'users' => UserTest::create()->id,
        };
    }

    protected function getOtherArchiveFiles(string $type): array
    {
        return match ($type) {
            'volumes' => [
                'users.json',
                'label_trees.json',
                'images.csv',
                'image_labels.csv',
                'image_annotations.csv',
                'image_annotation_labels.csv',
                'videos.csv',
                'video_labels.csv',
                'video_annotations.csv',
                'video_annotation_labels.csv',
            ],
            'label-trees' => ['users.json'],
            'users' => [],
        };
    }

    protected function getAllIdsExcept(string $type, int $excluded): array
    {
        return ExportType::fromRoute($type)
            ->query()
            ->where('id', '!=', $excluded)
            ->pluck('id')
            ->all();
    }

    protected function generateAndOpenArchive(): ZipArchive
    {
        $export = ExportFile::firstOrFail();
        (new GenerateExportJob($export))->handle();

        $path = $export->getStorageFilename();
        Storage::disk('exports')->assertExists($path);
        $zip = new ZipArchive;
        $this->assertTrue($zip->open(Storage::disk('exports')->path($path)));

        return $zip;
    }

    protected function getExportedIds(ZipArchive $zip, string $type): array
    {
        $file = match ($type) {
            'volumes' => 'volumes.json',
            'label-trees' => 'label_trees.json',
            'users' => 'users.json',
        };
        $content = $zip->getFromName($file);
        $this->assertNotFalse($content, "Missing {$file}.");

        return array_column(json_decode($content, true), 'id');
    }
}
