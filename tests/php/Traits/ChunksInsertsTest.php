<?php

namespace Biigle\Tests\Traits;

use Biigle\LabelSource;
use Biigle\Traits\ChunksInserts;
use Illuminate\Support\Facades\DB;
use TestCase;

class ChunksInsertsTest extends TestCase
{
    public function testInsertChunked()
    {
        config(['biigle.db_param_limit' => 5]);
        $inserts = $this->listenForInserts();
        $rows = array_map(fn ($i) => [
            'name' => "source {$i}",
            'description' => 'chunk test',
        ], range(1, 5));

        ChunksInsertsStub::insertChunked($rows);

        // Two parameters per row and at most five parameters per query.
        $this->assertSame([4, 4, 2], $inserts->all());
        $names = LabelSource::where('description', 'chunk test')
            ->orderBy('id')
            ->pluck('name')
            ->all();
        $this->assertSame(array_column($rows, 'name'), $names);
    }

    public function testInsertChunkedEmpty()
    {
        $inserts = $this->listenForInserts();
        ChunksInsertsStub::insertChunked([]);
        $this->assertEmpty($inserts->all());
    }

    public function testInsertChunkedRowExceedsLimit()
    {
        config(['biigle.db_param_limit' => 1]);
        $inserts = $this->listenForInserts();
        $rows = [
            ['name' => 'source 1', 'description' => 'chunk test'],
            ['name' => 'source 2', 'description' => 'chunk test'],
        ];

        ChunksInsertsStub::insertChunked($rows);

        // Rows can't be split so each row is inserted on its own.
        $this->assertSame([2, 2], $inserts->all());
        $this->assertSame(2, LabelSource::where('description', 'chunk test')->count());
    }

    /**
     * Collect the number of parameters of each insert query.
     */
    protected function listenForInserts()
    {
        $inserts = collect([]);
        DB::listen(function ($query) use ($inserts) {
            if (str_starts_with($query->sql, 'insert')) {
                $inserts->push(count($query->bindings));
            }
        });

        return $inserts;
    }
}

class ChunksInsertsStub extends LabelSource
{
    use ChunksInserts;

    protected $table = 'label_sources';
}
