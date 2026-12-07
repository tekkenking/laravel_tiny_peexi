<?php

namespace Tekkenking\TinyPeexi\Tests\Feature;

use Illuminate\Support\Facades\Http;
use Tekkenking\TinyPeexi\DTOs\AssetDto;
use Tekkenking\TinyPeexi\DTOs\VariantDto;
use Tekkenking\TinyPeexi\Services\TinyPeexiClient;
use Tekkenking\TinyPeexi\Services\VariantBuilder;
use Tekkenking\TinyPeexi\Tests\TestCase;

// These are the exact override signatures supported by the live locked SDK.
class LegacyClient extends TinyPeexiClient
{
    public array $variants = [];
    public array $batches = [];
    public int $legacyVariantCalls = 0;
    public function delete(string $sha): bool { return true; }
    public function variant(string $sha): VariantBuilder { $this->legacyVariantCalls++; return parent::variant($sha); }
    public function requestVariant(array $payload): void { $this->variants[] = $payload; }
    public function requestBatchVariant(array $payload): void { $this->batches[] = $payload; }
}

class BackwardCompatibilityTest extends TestCase
{
    public function test_existing_subclasses_and_void_transport_hooks_still_work(): void
    {
        Http::fake();
        $client = new LegacyClient(config('tinypeexi'));
        $variant = $client->variant(self::SHA)->width(200)->generate();
        $this->assertSame('w200.webp', $variant->name);
        $this->assertCount(1, $client->variants);
        $this->assertNull($client->variant(self::SHA)->batch([200, 400]));
        $this->assertCount(1, $client->batches);
        $this->assertTrue($client->delete(self::SHA));
        Http::assertNothingSent();
    }

    public function test_new_metadata_does_not_expand_existing_dto_json_responses(): void
    {
        $asset = new AssetDto(self::SHA, self::ASSET_ID, 'acme', 'queued', 'opaque/key');
        $this->assertSame(['sha' => self::SHA], json_decode(json_encode($asset), true));
        $this->assertSame(self::ASSET_ID, $asset->toArray()['id']);
        $variant = new VariantDto(self::SHA, 'w200.webp', 'webp', 'https://media.test/photo', self::ASSET_ID, 'variant-id');
        $this->assertSame(['sha' => self::SHA, 'name' => 'w200.webp', 'format' => 'webp', 'deliveryUrl' => 'https://media.test/photo'], json_decode(json_encode($variant), true));
        $this->assertSame(self::ASSET_ID, $variant->toArray()['assetId']);
    }

    public function test_existing_multifile_calls_remain_one_request_unless_chunking_is_chosen(): void
    {
        Http::fake(['*' => Http::response(array_map(fn ($n) => $this->assetItem($n), range(1, 12)))]);
        $client = new TinyPeexiClient(config('tinypeexi'));
        $files = array_map(fn ($n) => $this->tempFile("legacy-{$n}.jpg"), range(1, 12));
        $this->assertCount(12, $client->uploadMany($files));
        Http::assertSentCount(1);
    }

    public function test_old_single_object_upload_response_still_works(): void
    {
        Http::fake(['*' => Http::response(['sha' => self::SHA])]);
        $client = new TinyPeexiClient(config('tinypeexi'));
        $this->assertSame(self::SHA, $client->upload($this->tempFile())->sha);
    }
    public function test_identical_hashes_keep_separate_receipts_and_delivery_selectors(): void
    {
        $first = $this->assetItem(1);
        $second = $first;
        $second['id'] = '99999999-2222-4333-8444-555555555555';
        Http::fake(['*' => Http::response([$first, $second])]);
        $client = new TinyPeexiClient(config('tinypeexi'));
        [$a, $b] = $client->uploadMany([$this->tempFile('a.jpg'), $this->tempFile('b.jpg')]);
        $this->assertSame($a->sha, $b->sha);
        $this->assertNotSame($a->id, $b->id);
        $this->assertNotSame($client->thumbnailUrl($a), $client->thumbnailUrl($b));
    }
    public function test_jobs_without_reference_ids_still_call_the_legacy_variant_override(): void
    {
        Http::fake();
        $client = new LegacyClient(config('tinypeexi'));
        (new \Tekkenking\TinyPeexi\Jobs\GenerateTinyPeexiVariantJob(self::SHA, ['w' => 200]))->handle($client);
        $this->assertSame(1, $client->legacyVariantCalls);
        $this->assertCount(1, $client->variants);
        Http::assertNothingSent();
    }
}
