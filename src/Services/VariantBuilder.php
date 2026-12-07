<?php

namespace Tekkenking\TinyPeexi\Services;

use Tekkenking\TinyPeexi\DTOs\AssetDto;
use Tekkenking\TinyPeexi\DTOs\VariantBatchDto;
use Tekkenking\TinyPeexi\DTOs\VariantDto;
use Tekkenking\TinyPeexi\Exceptions\TinyPeexiException;

/**
 * Fluent builder for creating image variants.
 *
 * Usage:
 *   TinyPeexi::variant($sha)
 *       ->resize(800)
 *       ->format('webp')
 *       ->quality(85)
 *       ->generate();
 *
 * Pass the upload's asset id, TinyPeexi::variant($sha, $asset->id) or
 * TinyPeexi::variant($asset), so the variant is made from that upload
 * even when the same file was uploaded more than once.
 */
class VariantBuilder
{
    /** The format sent when none is chosen. TinyPeexi's own default is png. */
    public const DEFAULT_FORMAT = 'webp';

    protected TinyPeexiClient $client;
    protected string $sha;
    protected array $config;
    protected array $params = [];
    protected ?string $assetId;
    protected ?string $tenant;

    /** The name TinyPeexi gave the variant last generated, used by url(). */
    protected ?string $generatedName = null;

    public function __construct(TinyPeexiClient $client, string $sha, array $config, ?string $assetId = null, ?string $tenant = null)
    {
        $this->client = $client;
        $this->sha = $sha;
        $this->config = $config;
        $this->assetId = $assetId;
        $this->tenant = $tenant;
    }

    /**
     * Make the variant from this upload: its asset id, or the AssetDto.
     */
    public function forAsset(string|AssetDto $asset): static
    {
        $this->assetId = $asset instanceof AssetDto ? $asset->id : $asset;
        if ($asset instanceof AssetDto) {
            $this->tenant = $asset->tenant;
        }

        return $this;
    }

    // =========================================================================
    // DIMENSIONS
    // =========================================================================

    /**
     * Set the target width in pixels.
     *
     * @param int $width Target width (1-10000)
     */
    public function width(int $width): static
    {
        $this->params['w'] = $width;
        return $this;
    }

    /**
     * Set the target height in pixels.
     *
     * @param int $height Target height (1-10000)
     */
    public function height(int $height): static
    {
        $this->params['h'] = $height;
        return $this;
    }

    /**
     * Shortcut to set width (and optionally height).
     *
     * @param int $width
     * @param int|null $height
     */
    public function resize(int $width, ?int $height = null): static
    {
        $this->params['w'] = $width;
        if ($height !== null) {
            $this->params['h'] = $height;
        }
        return $this;
    }

    /**
     * Set how the image fits within target dimensions.
     *
     * Supported: 'cover', 'contain', 'fill', 'inside', 'outside'
     *
     * @param string $mode
     */
    public function fit(string $mode): static
    {
        $this->params['fit'] = $mode;
        return $this;
    }

    /**
     * Set device pixel ratio multiplier (1.0 - 4.0).
     *
     * @param float $dpr
     */
    public function dpr(float $dpr): static
    {
        $this->params['dpr'] = $dpr;
        return $this;
    }

    // =========================================================================
    // OUTPUT FORMAT
    // =========================================================================

    /**
     * Set the output format.
     *
     * Supported: 'jpeg', 'png', 'webp', 'avif', 'gif', 'tiff', 'ico', 'svg'
     *
     * @param string $format
     */
    public function format(string $format): static
    {
        $this->params['format'] = strtolower($format);
        return $this;
    }

    /**
     * Set compression quality (1-100).
     *
     * @param int $quality
     */
    public function quality(int $quality): static
    {
        $this->params['q'] = $quality;
        return $this;
    }

    /**
     * Enable progressive JPEG encoding.
     */
    public function progressive(bool $enabled = true): static
    {
        $this->params['progressive'] = $enabled;
        return $this;
    }

    /**
     * Strip EXIF metadata from the output.
     */
    public function stripMetadata(bool $strip = true): static
    {
        $this->params['strip_metadata'] = $strip;
        return $this;
    }

    // =========================================================================
    // CROPPING
    // =========================================================================

    /**
     * Set the crop anchor position.
     *
     * Supported: 'center', 'top', 'bottom', 'left', 'right',
     *            'topleft', 'topright', 'bottomleft', 'bottomright',
     *            'face', 'entropy', 'attention'
     *
     * @param string $position
     */
    public function crop(string $position): static
    {
        $this->params['crop'] = strtolower($position);
        return $this;
    }

    /**
     * Set a manual crop rectangle.
     *
     * @param int $x
     * @param int $y
     * @param int $width
     * @param int $height
     */
    public function cropRect(int $x, int $y, int $width, int $height): static
    {
        $this->params['crop_rect'] = [
            'x' => $x,
            'y' => $y,
            'width' => $width,
            'height' => $height,
        ];
        return $this;
    }

    /**
     * Auto-trim whitespace borders from the image.
     *
     * @param int|null $threshold Trim color tolerance (0-255)
     */
    public function trim(?int $threshold = null): static
    {
        $this->params['trim'] = true;
        if ($threshold !== null) {
            $this->params['trim_threshold'] = $threshold;
        }
        return $this;
    }

    // =========================================================================
    // ORIENTATION
    // =========================================================================

    /**
     * Rotate the image.
     *
     * Supported: 0, 90, 180, 270, -90
     *
     * @param int $degrees
     */
    public function rotate(int $degrees): static
    {
        $this->params['rotate'] = $degrees;
        return $this;
    }

    /**
     * Flip the image.
     *
     * Supported: 'h' (horizontal), 'v' (vertical), 'both'
     *
     * @param string $direction
     */
    public function flip(string $direction): static
    {
        $this->params['flip'] = strtolower($direction);
        return $this;
    }

    /**
     * Auto-fix EXIF orientation.
     */
    public function autoOrient(bool $enabled = true): static
    {
        $this->params['auto_orient'] = $enabled;
        return $this;
    }

    // =========================================================================
    // EFFECTS
    // =========================================================================

    /**
     * Apply Gaussian blur.
     *
     * @param float $sigma Blur sigma (0.3 - 1000.0)
     */
    public function blur(float $sigma): static
    {
        $this->params['blur'] = $sigma;
        return $this;
    }

    /**
     * Apply sharpening.
     *
     * @param float $amount Sharpen amount (0.5 - 10.0)
     */
    public function sharpen(float $amount): static
    {
        $this->params['sharpen'] = $amount;
        return $this;
    }

    /**
     * Adjust brightness.
     *
     * @param float $value 0.1 = dark, 1.0 = normal, 10.0 = bright
     */
    public function brightness(float $value): static
    {
        $this->params['brightness'] = $value;
        return $this;
    }

    /**
     * Adjust contrast.
     *
     * @param float $value 0.1 = low, 1.0 = normal, 10.0 = high
     */
    public function contrast(float $value): static
    {
        $this->params['contrast'] = $value;
        return $this;
    }

    /**
     * Adjust saturation.
     *
     * @param float $value 0.0 = grayscale, 1.0 = normal, 2.0 = vivid
     */
    public function saturation(float $value): static
    {
        $this->params['saturation'] = $value;
        return $this;
    }

    /**
     * Convert to grayscale.
     */
    public function grayscale(bool $enabled = true): static
    {
        $this->params['grayscale'] = $enabled;
        return $this;
    }

    // =========================================================================
    // CANVAS / E-COMMERCE
    // =========================================================================

    /**
     * Set the background color.
     *
     * Supported: 'white', 'transparent', or hex like 'ffffff' / '#FFFFFF'
     *
     * @param string $color
     */
    public function background(string $color): static
    {
        $this->params['bg'] = $color;
        return $this;
    }

    /**
     * Set a square canvas size for e-commerce style images.
     *
     * @param int $size Canvas size in pixels (max 4096)
     */
    public function canvas(int $size): static
    {
        $this->params['canvas'] = $size;
        return $this;
    }

    /**
     * Set padding from canvas edge.
     *
     * @param int $padding Padding in pixels (max 1024)
     */
    public function pad(int $padding): static
    {
        $this->params['pad'] = $padding;
        return $this;
    }

    /**
     * Request AI background removal. Requires Pro tier or BG service enabled.
     */
    public function removeBg(bool $enabled = true): static
    {
        $this->params['remove_bg'] = $enabled;
        return $this;
    }

    /**
     * Mark this variant as an e-commerce operation.
     * This is a semantic flag — combine with canvas(), pad(), background() for full effect.
     */
    public function ecommerce(): static
    {
        $this->params['ecommerce'] = true;
        return $this;
    }

    /**
     * Shorthand for creating a standard e-commerce product image.
     *
     * Uses defaults from config('tinypeexi.defaults.ecommerce') merged with
     * any overrides you pass in.
     *
     * @param int|null $canvasSize  Square canvas size (default: 1024)
     * @param int|null $padding     Padding from edge (default: 40)
     * @param string|null $background Background color (default: 'white')
     * @param string|null $format   Output format (default: 'jpeg')
     * @param int|null $quality     Compression quality (default: 85)
     * @return VariantDto
     * @throws TinyPeexiException
     */
    public function ecommerceVariant(
        ?int $canvasSize = null,
        ?int $padding = null,
        ?string $background = null,
        ?string $format = null,
        ?int $quality = null,
    ): VariantDto {
        $defaults = $this->config['defaults']['ecommerce'] ?? [];

        $this->params['ecommerce'] = true;
        $this->params['canvas'] = $canvasSize ?? ($defaults['canvas'] ?? 1024);
        $this->params['pad'] = $padding ?? ($defaults['pad'] ?? 40);
        $this->params['bg'] = $background ?? ($defaults['background'] ?? 'white');
        $this->params['format'] = $format ?? ($defaults['format'] ?? 'webp');
        $this->params['q'] = $quality ?? ($defaults['quality'] ?? 85);

        return $this->generate();
    }

    // =========================================================================
    // WATERMARK
    // =========================================================================

    /**
     * Add an image watermark.
     *
     * @param string $assetSha SHA256 of the watermark image asset
     * @param string $position Position: 'center', 'topleft', 'topright', 'bottomleft', 'bottomright', 'tile'
     * @param float $opacity Opacity 0.0 - 1.0
     * @param float $scale Scale relative to image 0.01 - 1.0
     */
    public function watermark(
        string $assetSha,
        string $position = 'bottomright',
        float $opacity = 0.5,
        float $scale = 0.15,
    ): static {
        $this->params['watermark'] = $assetSha;
        $this->params['wm_pos'] = $position;
        $this->params['wm_opacity'] = $opacity;
        $this->params['wm_scale'] = $scale;
        return $this;
    }

    // =========================================================================
    // PRESETS
    // =========================================================================

    /**
     * Apply a named preset from config('tinypeexi.defaults').
     *
     * Example:
     *   TinyPeexi::variant($sha)->preset('thumbnail')->generate();
     *
     * @param string $name The preset name (e.g. 'thumbnail', 'ecommerce', 'watermarked')
     */
    public function preset(string $name): static
    {
        $presets = $this->config['defaults'] ?? [];

        if (!isset($presets[$name])) {
            throw new TinyPeexiException("Preset '{$name}' not found in tinypeexi config.");
        }

        $preset = $presets[$name];

        // Map preset keys to the API parameter names
        $keyMap = [
            'width' => 'w',
            'height' => 'h',
            'quality' => 'q',
            'background' => 'bg',
        ];

        foreach ($preset as $key => $value) {
            $paramKey = $keyMap[$key] ?? $key;
            $this->params[$paramKey] = $value;
        }

        return $this;
    }

    // =========================================================================
    // BATCH
    // =========================================================================

    /**
     * Generate multiple size variants in one call.
     *
     * Kept for compatibility: batchResult() does the same and returns what
     * TinyPeexi accepted, with each width's URL.
     *
     * @param array $sizes Array of widths, e.g. [400, 800, 1200]
     * @param string|null $format Output format for all sizes
     * @throws TinyPeexiException
     */
    public function batch(array $sizes, ?string $format = null): void
    {
        $format = strtolower($format ?? $this->params['format'] ?? self::DEFAULT_FORMAT);
        $params = $this->params;
        unset($params['w']);
        $payload = array_merge(['sha' => $this->sha], $params, $this->selector(), ['sizes' => implode(',', $sizes), 'format' => $format]);
        $this->client->requestBatchVariant($payload);
    }

    /**
     * Ask for several widths at once, each with this builder's other
     * transforms, and get back what TinyPeexi accepted and each width's URL.
     * Accepted isn't ready: until a width is, its URL serves a fallback.
     *
     * @param array<int, int> $sizes Widths, e.g. [400, 800, 1200]
     * @throws TinyPeexiException
     */
    public function batchResult(array $sizes, ?string $format = null): VariantBatchDto
    {
        $format = strtolower($format ?? $this->params['format'] ?? self::DEFAULT_FORMAT);
        $params = $this->params;
        unset($params['w']);
        $payload = array_merge(['sha' => $this->sha], $params, $this->selector(), ['sizes' => implode(',', $sizes), 'format' => $format]);

        $response = $this->client->requestBatchVariantResult($payload);
        if ($response === null) {
            throw new TinyPeexiException('A legacy transport override supplied no batch metadata; override requestBatchVariantResult() to support batchResult().');
        }
        $body = (array) $response->json();
        $enqueued = array_map('intval', (array) ($body['enqueued'] ?? $sizes));
        $batchId = $response->header('X-Variant-Batch-ID') ?: null;
        //Left out by TinyPeexi when the list is very long.
        $names = json_decode($response->header('X-Variant-Names') ?: 'null', true);
        $names = is_array($names) ? array_values(array_map('strval', $names)) : null;

        $urls = [];
        foreach ($enqueued as $width) {
            $urls[$width] = $this->batchUrl($width, $format, $names, $batchId);
        }

        return new VariantBatchDto((bool) ($body['ok'] ?? true), $this->sha, $this->assetId, $format, $enqueued, $batchId, $names, $urls);
    }

    /**
     * A batch width's URL: by the name TinyPeexi gave it when known, else by
     * the plain name and the batch id, which TinyPeexi maps to the real one.
     *
     * @param array<int, string>|null $names
     */
    protected function batchUrl(int $width, string $format, ?array $names, ?string $batchId): string
    {
        foreach ($names ?? [] as $name) {
            if (str_starts_with($name, "w{$width}.") || str_starts_with($name, "w{$width}-")) {
                return $this->client->deliveryUrl($this->sha, $name, $this->assetId, [], $this->tenant);
            }
        }

        return $this->client->deliveryUrl($this->sha, self::basicName($width, $format), $this->assetId, ['batch_id' => $batchId], $this->tenant);
    }

    // =========================================================================
    // EXECUTE
    // =========================================================================

    /**
     * Ask TinyPeexi to make the variant. It answers that it accepted the
     * job, not that the variant is ready; until it is, the URL serves a
     * smaller ready size or the original.
     *
     * @return VariantDto With the name TinyPeexi gave it, which for advanced
     *         transforms is w{width}-{id}.{ext}, not w{width}.{ext}.
     * @throws TinyPeexiException
     */
    public function generate(): VariantDto
    {
        //Sent even when not chosen, so the URL's format is the one made.
        $format = strtolower($this->params['format'] ?? self::DEFAULT_FORMAT);
        $payload = array_merge(['sha' => $this->sha], $this->params, $this->selector(), ['format' => $format]);

        $response = $this->client->requestVariantResult($payload);
        $name = $response?->header('X-Variant-Name') ?: $this->plainName();
        $this->generatedName = $name;

        return new VariantDto(
            sha: $this->sha,
            name: $name,
            format: $format,
            deliveryUrl: $this->client->deliveryUrl($this->sha, $name, $this->assetId, [], $this->tenant),
            assetId: $this->assetId,
            variantId: $response?->header('X-Variant-ID') ?: null,
        );
    }

    /**
     * The asset id to send, when one was chosen.
     *
     * @return array<string, string>
     */
    protected function selector(): array
    {
        return $this->assetId !== null ? ['asset_id' => $this->assetId] : [];
    }

    /**
     * The plain name of a width in a format: w200.webp. JPEG is named .jpg,
     * as TinyPeexi names it.
     */
    public static function basicName(int $width, string $format): string
    {
        $extension = strtolower($format) === 'jpeg' ? 'jpg' : strtolower($format);

        return "w{$width}.{$extension}";
    }

    /**
     * This builder's width and format as a plain name, or 'original' with no width.
     */
    protected function plainName(): string
    {
        $width = $this->params['w'] ?? null;

        return $width ? self::basicName((int) $width, $this->params['format'] ?? self::DEFAULT_FORMAT) : 'original';
    }

    /**
     * The parameters set so far, by their API names (useful for debugging).
     */
    public function toArray(): array
    {
        return $this->params;
    }

    /**
     * Set a raw transformation parameter by its API key.
     * Useful for helpers and dynamic array options.
     */
    public function setRawParam(string $key, mixed $value): static
    {
        $this->params[$key] = $value;
        return $this;
    }

    /**
     * Get the public delivery URL for this variant without verifying it exists on the backend.
     * This is useful for rapid frontend generation without waiting on API calls.
     */
    public function url(): string
    {
        //After generate(), the name TinyPeexi gave it. Before, the plain
        //w{width}.{format} name, which is right for a width and format
        //alone: TinyPeexi names advanced transforms itself.
        $name = $this->generatedName ?? $this->plainName();

        return $this->client->deliveryUrl($this->sha, $name, $this->assetId, [], $this->tenant);
    }

    /**
     * Magic method to auto-generate the URL when treated as a string.
     * Use this directly inside Blade views!
     */
    public function __toString(): string
    {
        return $this->url();
    }
}
