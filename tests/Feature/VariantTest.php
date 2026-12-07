<?php

namespace Tekkenking\TinyPeexi\Tests\Feature;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tekkenking\TinyPeexi\DTOs\AssetDto;
use Tekkenking\TinyPeexi\DTOs\VariantDto;
use Tekkenking\TinyPeexi\Exceptions\AmbiguousAssetException;
use Tekkenking\TinyPeexi\Facades\TinyPeexi;
use Tekkenking\TinyPeexi\Tests\TestCase;

class VariantTest extends TestCase
{
    private const VARIANT_ID = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';

    private function cdn(string $name, string $query = ''): string
    {
        return 'https://cdn.tinypeexi.test/m/acme/'.self::SHA.'/'.$name.($query !== '' ? '?'.$query : '');
    }

    public function test_generate_sends_the_asset_id_and_uses_the_name_tinypeexi_gives(): void
    {
        $advanced = 'w200-'.self::VARIANT_ID.'.webp';
        Http::fake(['*' => Http::response(['ok' => true], 200, ['X-Variant-ID' => self::VARIANT_ID, 'X-Variant-Name' => $advanced])]);

        $variant = TinyPeexi::variantForAsset(self::SHA, self::ASSET_ID)->resize(200, 100)->generate();

        $this->assertInstanceOf(VariantDto::class, $variant);
        $this->assertSame($advanced, $variant->name);
        $this->assertSame(self::VARIANT_ID, $variant->variantId);
        $this->assertSame(self::ASSET_ID, $variant->assetId);
        $this->assertSame('webp', $variant->format);
        $this->assertSame($this->cdn($advanced, 'asset_id='.self::ASSET_ID), $variant->url());

        Http::assertSent(fn (Request $r) => $r->method() === 'POST'
            && str_starts_with($r->url(), 'https://api.tinypeexi.test/v1/variants?')
            && $this->queryOf($r) === ['sha' => self::SHA, 'w' => '200', 'h' => '100', 'asset_id' => self::ASSET_ID, 'format' => 'webp']);
    }

    public function test_it_always_sends_the_format_its_url_names(): void
    {
        //TinyPeexi's own default is png; without sending webp, w400.webp would never be made.
        Http::fake(['*' => Http::response(['ok' => true], 200, ['X-Variant-Name' => 'w400.webp'])]);

        $variant = TinyPeexi::variant(self::SHA)->width(400)->generate();

        $this->assertSame('w400.webp', $variant->name);
        $this->assertSame($this->cdn('w400.webp'), $variant->url());
        Http::assertSent(fn (Request $r) => ($this->queryOf($r)['format'] ?? null) === 'webp');
    }

    public function test_jpeg_is_named_jpg_like_tinypeexi_names_it(): void
    {
        Http::fake(['*' => Http::response(['ok' => true])]);

        $variant = TinyPeexi::variant(self::SHA)->width(400)->format('JPEG')->generate();

        $this->assertSame('w400.jpg', $variant->name);
    }

    public function test_the_asset_itself_gives_its_id_and_tenant(): void
    {
        Http::fake(['*' => Http::response(['ok' => true], 200, ['X-Variant-Name' => 'w300.webp'])]);
        $asset = new AssetDto(self::SHA, self::ASSET_ID, 'other-tenant');

        $variant = TinyPeexi::variantForAsset($asset)->width(300)->generate();

        $this->assertSame('https://cdn.tinypeexi.test/m/other-tenant/'.self::SHA.'/w300.webp?asset_id='.self::ASSET_ID, $variant->url());
        $this->assertSame(self::ASSET_ID, TinyPeexi::variant(self::SHA)->forAsset($asset)->generate()->assetId);
    }

    public function test_url_needs_no_request_and_follows_generate(): void
    {
        Http::fake(['*' => Http::response(['ok' => true], 200, ['X-Variant-Name' => 'w800-'.self::VARIANT_ID.'.webp'])]);
        $builder = TinyPeexi::variantForAsset(self::SHA, self::ASSET_ID)->width(800)->blur(2);

        $this->assertSame($this->cdn('w800.webp', 'asset_id='.self::ASSET_ID), (string) $builder);
        Http::assertNothingSent();

        $builder->generate();

        $this->assertSame($this->cdn('w800-'.self::VARIANT_ID.'.webp', 'asset_id='.self::ASSET_ID), $builder->url());
        $this->assertSame($this->cdn('original'), TinyPeexi::variant(self::SHA)->url());
    }

    public function test_a_shared_hash_without_an_asset_id_says_what_to_do(): void
    {
        Http::fake(['*' => Http::response('Multiple asset references match this hash; specify asset_id', 409)]);

        $this->expectException(AmbiguousAssetException::class);
        $this->expectExceptionMessage("Pass the upload's asset id");

        TinyPeexi::variant(self::SHA)->width(200)->generate();
    }

    public function test_batch_result_gives_each_width_by_its_real_name(): void
    {
        $names = ['w400-'.self::VARIANT_ID.'.webp', 'w800-'.self::VARIANT_ID.'.webp'];
        Http::fake(['*' => Http::response(['ok' => true, 'format' => 'webp', 'enqueued' => [400, 800]], 200, [
            'X-Variant-Batch-ID' => 'batch-uuid',
            'X-Variant-Names' => json_encode($names),
        ])]);

        $batch = TinyPeexi::variantForAsset(self::SHA, self::ASSET_ID)->width(999)->sharpen(1.5)->batchResult([400, 800], 'webp');

        $this->assertTrue($batch->ok);
        $this->assertSame(self::SHA, $batch->sha);
        $this->assertSame(self::ASSET_ID, $batch->assetId);
        $this->assertSame([400, 800], $batch->enqueued);
        $this->assertSame('batch-uuid', $batch->batchId);
        $this->assertSame($names, $batch->variantNames);
        $this->assertSame($this->cdn($names[1], 'asset_id='.self::ASSET_ID), $batch->url(800));
        $this->assertNull($batch->url(1200));

        Http::assertSent(fn (Request $r) => str_starts_with($r->url(), 'https://api.tinypeexi.test/v1/variants/batch?')
            && $this->queryOf($r) === ['sha' => self::SHA, 'sharpen' => '1.5', 'asset_id' => self::ASSET_ID, 'sizes' => '400,800', 'format' => 'webp']);
    }

    public function test_without_the_names_header_a_batch_url_uses_the_batch_id(): void
    {
        Http::fake(['*' => Http::response(['ok' => true, 'format' => 'jpeg', 'enqueued' => [400]], 200, ['X-Variant-Batch-ID' => 'batch-uuid'])]);

        $batch = TinyPeexi::variantForAsset(self::SHA, self::ASSET_ID)->batchResult([400], 'jpeg');

        $this->assertNull($batch->variantNames);
        $this->assertSame($this->cdn('w400.jpg', 'asset_id='.self::ASSET_ID.'&batch_id=batch-uuid'), $batch->url(400));
    }

    public function test_batch_still_returns_nothing(): void
    {
        Http::fake(['*' => Http::response(['ok' => true, 'format' => 'webp', 'enqueued' => [400]])]);

        $this->assertNull(TinyPeexi::variant(self::SHA)->batch([400]));
        Http::assertSent(fn (Request $r) => ($this->queryOf($r)['format'] ?? null) === 'webp' && ($this->queryOf($r)['sha'] ?? null) === self::SHA);
    }

    public function test_original_and_thumbnail_urls_name_the_upload(): void
    {
        $asset = new AssetDto(self::SHA, self::ASSET_ID, 'acme');

        $this->assertSame($this->cdn('original', 'asset_id='.self::ASSET_ID), TinyPeexi::originalUrl($asset));
        $this->assertSame($this->cdn('w120.webp', 'asset_id='.self::ASSET_ID), TinyPeexi::thumbnailUrl($asset));
        $this->assertSame($this->cdn('w300.jpg'), TinyPeexi::thumbnailUrl(self::SHA, null, 300, 'jpeg'));
    }

    public function test_the_helper_takes_an_asset_id(): void
    {
        $this->assertSame($this->cdn('w200.webp', 'asset_id='.self::ASSET_ID), (string) tinypeexi(self::SHA, ['width' => 200], self::ASSET_ID));
    }
}
