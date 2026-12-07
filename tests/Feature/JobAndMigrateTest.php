<?php

namespace Tekkenking\TinyPeexi\Tests\Feature;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tekkenking\TinyPeexi\Jobs\GenerateTinyPeexiVariantJob;
use Tekkenking\TinyPeexi\Services\TinyPeexiClient;
use Tekkenking\TinyPeexi\Tests\TestCase;

class JobAndMigrateTest extends TestCase
{
    public function test_the_job_makes_the_variant_from_its_upload(): void
    {
        Http::fake(['*' => Http::response(['ok' => true])]);

        (new GenerateTinyPeexiVariantJob(self::SHA, ['w' => 800], self::ASSET_ID))->handle(app(TinyPeexiClient::class));

        Http::assertSent(fn (Request $r) => ($this->queryOf($r)['asset_id'] ?? null) === self::ASSET_ID);
    }

    public function test_a_job_queued_before_asset_ids_still_runs(): void
    {
        Http::fake(['*' => Http::response(['ok' => true])]);
        //A job as the previous version queued it: no assetId property at all.
        $class = GenerateTinyPeexiVariantJob::class;
        $old = 'O:'.strlen($class).':"'.$class.'":2:{s:3:"sha";s:64:"'.self::SHA.'";s:6:"params";a:1:{s:1:"w";i:800;}}';
        $job = unserialize($old);

        $this->assertNull($job->assetId);
        $job->handle(app(TinyPeexiClient::class));
        Http::assertSent(fn (Request $r) => !array_key_exists('asset_id', $this->queryOf($r)));
    }

    public function test_migrate_uploads_ten_per_request_and_records_each_asset_id(): void
    {
        Queue::fake();
        $n = 0;
        Http::fake(function (Request $request) use (&$n) {
            return Http::response(array_map(fn () => $this->assetItem(++$n), $request->data()));
        });

        $dir = sys_get_temp_dir().'/tinypeexi-migrate-'.getmypid().'-'.uniqid();
        mkdir($dir);
        foreach (range(1, 12) as $i) {
            file_put_contents("{$dir}/img{$i}.jpg", "bytes-{$i}");
        }
        $csv = storage_path('app/tinypeexi_migration_results.csv');
        @unlink($csv);

        $this->artisan('tinypeexi:migrate', ['--path' => $dir, '--variants' => 'w800', '--batch' => 10])->assertExitCode(0);

        Http::assertSentCount(2);
        $rows = array_map('str_getcsv', file($csv, FILE_IGNORE_NEW_LINES));
        $this->assertSame(['Original name', 'Sha name', 'Time of success', 'Asset id'], $rows[0]);
        $this->assertCount(13, $rows);
        $this->assertMatchesRegularExpression('/^11111111-2222-4333-8444-0000000000\d\d$/', $rows[12][3]);
        Queue::assertPushed(GenerateTinyPeexiVariantJob::class, 12);
        Queue::assertPushed(GenerateTinyPeexiVariantJob::class, fn ($job) => $job->assetId !== null && $job->params === ['w' => 800]);
        @unlink($csv);
    }

    public function test_migrate_filters_files_and_skips_those_already_recorded(): void
    {
        Queue::fake();
        $n = 0;
        Http::fake(function (Request $request) use (&$n) {
            return Http::response(array_map(fn () => $this->assetItem(++$n), $request->data()));
        });

        $dir = sys_get_temp_dir().'/tinypeexi-filter-'.getmypid().'-'.uniqid();
        mkdir($dir);
        foreach (['product_a.jpg', 'product_b.png', 'user_c.jpg', 'product_d.txt'] as $name) {
            file_put_contents("{$dir}/{$name}", $name);
        }
        $csv = storage_path('app/tinypeexi_migration_results.csv');
        @unlink($csv);
        $options = ['--path' => $dir, '--ext' => 'jpg|.png', '--starts-with' => 'product_'];

        $this->artisan('tinypeexi:migrate', $options)->assertExitCode(0);
        $this->artisan('tinypeexi:migrate', $options)->assertExitCode(0);

        //One request for product_a.jpg and product_b.png; the second run skips both.
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $r) => count($r->data()) === 2 && $r->hasFile('files[]', 'product_b.png', 'product_b.png'));
        $this->assertCount(3, file($csv, FILE_IGNORE_NEW_LINES));
        @unlink($csv);
    }
}
