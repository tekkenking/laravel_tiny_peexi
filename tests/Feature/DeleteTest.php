<?php

namespace Tekkenking\TinyPeexi\Tests\Feature;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tekkenking\TinyPeexi\DTOs\AssetDto;
use Tekkenking\TinyPeexi\Exceptions\AmbiguousAssetException;
use Tekkenking\TinyPeexi\Exceptions\TinyPeexiException;
use Tekkenking\TinyPeexi\Facades\TinyPeexi;
use Tekkenking\TinyPeexi\Tests\TestCase;

class DeleteTest extends TestCase
{
    public function test_it_deletes_one_upload_by_its_asset_id(): void
    {
        Http::fake(['*' => Http::response('', 204)]);

        $this->assertTrue(TinyPeexi::deleteReference(self::SHA, self::ASSET_ID));

        Http::assertSent(fn (Request $r) => $r->method() === 'DELETE'
            && $r->url() === 'https://api.tinypeexi.test/v1/assets/'.self::SHA.'?asset_id='.self::ASSET_ID);
    }

    public function test_it_takes_the_asset_itself(): void
    {
        Http::fake(['*' => Http::response('', 204)]);

        TinyPeexi::deleteReference(new AssetDto(self::SHA, self::ASSET_ID));

        Http::assertSent(fn (Request $r) => $this->queryOf($r) === ['asset_id' => self::ASSET_ID]);
    }

    public function test_without_an_asset_id_it_sends_the_hash_alone(): void
    {
        Http::fake(['*' => Http::response('', 204)]);

        TinyPeexi::delete(self::SHA);

        Http::assertSent(fn (Request $r) => $r->url() === 'https://api.tinypeexi.test/v1/assets/'.self::SHA);
    }

    public function test_a_hash_shared_by_several_uploads_throws_and_is_not_retried(): void
    {
        Http::fake(['*' => Http::response('Multiple asset references match this hash; specify asset_id', 409)]);

        try {
            TinyPeexi::delete(self::SHA);
            $this->fail('An AmbiguousAssetException was expected.');
        } catch (AmbiguousAssetException $e) {
            $this->assertSame(409, $e->status());
            $this->assertStringContainsString("Pass the upload's asset id", $e->getMessage());
        }

        Http::assertSentCount(1);
    }

    public function test_a_missing_upload_throws_with_the_reason(): void
    {
        Http::fake(['*' => Http::response('asset not found or already deleted', 404)]);

        $this->expectException(TinyPeexiException::class);
        $this->expectExceptionCode(404);
        $this->expectExceptionMessage('Delete failed (HTTP 404): asset not found or already deleted');

        TinyPeexi::deleteReference(self::SHA, self::ASSET_ID);
    }

    public function test_a_server_error_or_lost_connection_is_retried(): void
    {
        $calls = 0;
        Http::fake(function () use (&$calls) {
            return match (++$calls) {
                1 => throw new ConnectionException('reset'),
                2 => Http::response('internal error', 500),
                default => Http::response('', 204),
            };
        });

        $this->assertTrue(TinyPeexi::deleteReference(self::SHA, self::ASSET_ID));
        $this->assertSame(3, $calls);
    }

    public function test_it_gives_up_after_the_configured_retries(): void
    {
        config()->set('tinypeexi.advanced.retries', 1);
        $this->app->forgetInstance('tinypeexi');
        TinyPeexi::clearResolvedInstances();
        Http::fake(['*' => Http::response('down', 502)]);

        $this->expectExceptionCode(502);

        try {
            TinyPeexi::deleteReference(self::SHA, self::ASSET_ID);
        } finally {
            Http::assertSentCount(2);
        }
    }
}
