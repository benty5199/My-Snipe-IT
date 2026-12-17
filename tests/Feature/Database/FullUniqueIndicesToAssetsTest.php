<?php

namespace Tests\Feature\Database;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\QueryException;
use Tests\TestCase;

/**
 * DB-1 migration test: full-table (incl. soft-deleted) unique
 * constraints on asset_tag and serial.
 */
class FullUniqueIndicesToAssetsTest extends TestCase
{
    public function test_asset_tag_and_serial_unique_indices_exist(): void
    {
        $indices = collect(Schema::getIndexes('assets'))->keyBy('name');

        $this->assertArrayHasKey('uq_assets_asset_tag_all', $indices->all());
        $this->assertArrayHasKey('uq_assets_serial_all', $indices->all());
        $this->assertTrue((bool) $indices['uq_assets_asset_tag_all']['unique']);
        $this->assertTrue((bool) $indices['uq_assets_serial_all']['unique']);
    }

    public function test_duplicate_asset_tag_is_rejected_at_database_level(): void
    {
        DB::table('assets')->insert([
            'asset_tag' => 'TAG-DUP-1',
            'model_id' => null,
            'status_id' => null,
            'physical' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->expectException(QueryException::class);

        DB::table('assets')->insert([
            'asset_tag' => 'TAG-DUP-1',
            'model_id' => null,
            'status_id' => null,
            'physical' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_duplicate_non_empty_serial_is_rejected_but_null_serial_allowed(): void
    {
        DB::table('assets')->insert([
            'asset_tag' => 'TAG-SER-1',
            'serial' => 'SN-DUP-1',
            'physical' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        try {
            DB::table('assets')->insert([
                'asset_tag' => 'TAG-SER-2',
                'serial' => 'SN-DUP-1',
                'physical' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->fail('Expected a QueryException for duplicate serial.');
        } catch (QueryException $e) {
            // expected
        }

        // null serial should be allowed multiple times
        DB::table('assets')->insert([
            'asset_tag' => 'TAG-SER-3',
            'serial' => null,
            'physical' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('assets')->insert([
            'asset_tag' => 'TAG-SER-4',
            'serial' => null,
            'physical' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertSame(2, DB::table('assets')->whereNull('serial')->count());
    }
}
