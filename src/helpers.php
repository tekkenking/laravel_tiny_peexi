<?php

use Tekkenking\TinyPeexi\DTOs\AssetDto;
use Tekkenking\TinyPeexi\Facades\TinyPeexi;
use Tekkenking\TinyPeexi\Services\VariantBuilder;

if (!function_exists('tinypeexi')) {
    /**
     * Generate a TinyPeexi variant quickly inline, perfect for Blade templates.
     *
     * @param string|AssetDto $sha The SHA hash of the asset, or the asset itself
     * @param string|array|null $options A preset name (string) or an array of parameters
     * @param string|null $assetId The upload's asset id, when the same file may be uploaded more than once
     * @return VariantBuilder
     */
    function tinypeexi(string|AssetDto $sha, string|array|null $options = null, ?string $assetId = null): VariantBuilder
    {
        $builder = $assetId !== null || $sha instanceof AssetDto
            ? TinyPeexi::variantForAsset($sha, $assetId)
            : TinyPeexi::variant($sha);

        if (is_string($options)) {
            // Apply a preset
            $builder->preset($options);
        } elseif (is_array($options)) {
            // Apply manual parameters
            foreach ($options as $key => $value) {
                // Map common full-names backward to API keys for developer convenience
                $map = [
                    'width' => 'w',
                    'height' => 'h',
                    'quality' => 'q',
                    'background' => 'bg',
                ];

                $paramKey = $map[$key] ?? $key;

                // Expose internal setter logic dynamically
                $builder->setRawParam($paramKey, $value);
            }
        }

        return $builder;
    }
}
