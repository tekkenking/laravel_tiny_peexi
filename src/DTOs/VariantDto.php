<?php

namespace Tekkenking\TinyPeexi\DTOs;

/**
 * A variant TinyPeexi accepted to make. Accepting it doesn't mean it is
 * ready: until it is, its URL serves a smaller ready size or the original.
 */
class VariantDto implements \JsonSerializable
{
    public string $sha;

    /** The name TinyPeexi gave it, such as w200.webp, or w200-<id>.webp for advanced transforms. */
    public string $name;

    public string $format;

    public string $deliveryUrl;

    /** The upload it was made from, when one was chosen. */
    public ?string $assetId;

    /** TinyPeexi's id for this transform (X-Variant-ID). */
    public ?string $variantId;

    public function __construct(
        string $sha,
        string $name,
        string $format,
        string $deliveryUrl,
        ?string $assetId = null,
        ?string $variantId = null,
    ) {
        $this->sha = $sha;
        $this->name = $name;
        $this->format = $format;
        $this->deliveryUrl = $deliveryUrl;
        $this->assetId = $assetId;
        $this->variantId = $variantId;
    }

    /**
     * Get the public delivery URL for this variant.
     */
    public function url(): string
    {
        return $this->deliveryUrl;
    }
    public function toArray(): array
    {
        return $this->jsonSerialize() + ['assetId' => $this->assetId, 'variantId' => $this->variantId];
    }

    public function jsonSerialize(): array
    {
        return ['sha' => $this->sha, 'name' => $this->name, 'format' => $this->format, 'deliveryUrl' => $this->deliveryUrl];
    }
}
