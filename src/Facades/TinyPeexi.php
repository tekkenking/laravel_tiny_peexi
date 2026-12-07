<?php

namespace Tekkenking\TinyPeexi\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @method static \Tekkenking\TinyPeexi\DTOs\AssetDto upload(string|\Illuminate\Http\UploadedFile $file)
 * @method static array<int, \Tekkenking\TinyPeexi\DTOs\AssetDto> uploadMany(array|string|\Illuminate\Http\UploadedFile $files)
 * @method static bool deleteReference(string|\Tekkenking\TinyPeexi\DTOs\AssetDto $sha, ?string $assetId = null)
 * @method static \Tekkenking\TinyPeexi\Services\VariantBuilder variantForAsset(string|\Tekkenking\TinyPeexi\DTOs\AssetDto $sha, ?string $assetId = null)
 * @method static bool delete(string $sha)
 * @method static \Tekkenking\TinyPeexi\Services\VariantBuilder variant(string $sha)
 * @method static string originalUrl(string|\Tekkenking\TinyPeexi\DTOs\AssetDto $sha, ?string $assetId = null)
 * @method static string thumbnailUrl(string|\Tekkenking\TinyPeexi\DTOs\AssetDto $sha, ?string $assetId = null, int $width = 120, string $format = 'webp')
 * @method static string deliveryUrl(string $sha, string $name, ?string $assetId = null, array $query = [], ?string $tenant = null)
 *
 * @see \Tekkenking\TinyPeexi\Services\TinyPeexiClient
 */
class TinyPeexi extends Facade
{
    /**
     * Get the registered name of the component.
     *
     * @return string
     */
    protected static function getFacadeAccessor(): string
    {
        return 'tinypeexi';
    }
}
