<?php

namespace Tekkenking\TinyPeexi\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tekkenking\TinyPeexi\DTOs\AssetDto;
use Tekkenking\TinyPeexi\Exceptions\AmbiguousAssetException;
use Tekkenking\TinyPeexi\Exceptions\PartialUploadException;
use Tekkenking\TinyPeexi\Exceptions\TinyPeexiException;

class TinyPeexiClient
{
    /** Retry only what TinyPeexi refused before storing anything: a re-sent upload would store the file twice. */
    protected const RETRY_UPLOAD = 'upload';

    /** Retry a lost connection and server errors, never a refusal such as 404 or 409. */
    protected const RETRY_SAFE = 'safe';

    protected array $config;

    public function __construct(array $config)
    {
        $this->config = $config;
    }

    /**
     * Get a configured HTTP client instance ready to talk to aipeexi.
     * Retries are handled by send(), so that a refusal is never repeated.
     */
    protected function client(): PendingRequest
    {
        $apiUrl = rtrim($this->config['api_url'] ?? 'http://localhost:8080', '/');

        return Http::baseUrl($apiUrl)
            ->timeout((int) ($this->config['advanced']['timeout'] ?? 10))
            ->withToken((string) ($this->config['api_key'] ?? ''))
            ->acceptJson();
    }

    /**
     * Send a request, retrying as $policy allows, up to advanced.retries
     * more times. A connection that never came back throws.
     *
     * @param callable(PendingRequest): Response $request
     */
    protected function send(callable $request, string $policy, string $action): Response
    {
        $retries = max(0, (int) ($this->config['advanced']['retries'] ?? 3));
        $delay = max(0, (int) ($this->config['advanced']['retry_delay'] ?? 500));

        for ($attempt = 0; ; $attempt++) {
            try {
                $response = $request($this->client());
            } catch (ConnectionException $e) {
                //A lost upload may have been stored, so it is never re-sent.
                if ($policy === self::RETRY_UPLOAD || $attempt >= $retries) {
                    throw new TinyPeexiException("{$action} failed: TinyPeexi could not be reached. {$e->getMessage()}", 0, $e);
                }
                usleep($delay * 1000);

                continue;
            }

            if (!$this->shouldRetry($response, $policy) || $attempt >= $retries) {
                return $response;
            }
            usleep($delay * 1000);
        }
    }

    protected function shouldRetry(Response $response, string $policy): bool
    {
        $status = $response->status();

        //429: too many requests. 503: TinyPeexi asks for the request again.
        if ($status === 429 || $status === 503) {
            return true;
        }

        return $policy === self::RETRY_SAFE && in_array($status, [500, 502, 504], true);
    }

    /**
     * Upload an asset to the Lossless Media Service.
     *
     * @param string|UploadedFile $file Path to file or Laravel UploadedFile instance
     * @return AssetDto
     * @throws TinyPeexiException
     */
    public function upload(string|UploadedFile $file): AssetDto
    {
        return $this->uploadRequest([$file], 'Upload', 'file')[0];
    }

    /**
     * Upload several files. They are sent max_files_per_request at a time
     * (one request by default, preserving the legacy behavior). Chunking
     * is opt-in, and receipts come back in the order given.
     *
     * @param array<string|UploadedFile>|string|UploadedFile $files Array of files, or a single file/UploadedFile
     * @return array<AssetDto>
     * @throws TinyPeexiException When the first request fails: nothing was stored.
     * @throws PartialUploadException When a later one fails: $e->uploaded holds what was stored.
     */
    public function uploadMany(array|string|UploadedFile $files): array
    {
        $files = array_values(is_array($files) ? $files : [$files]);
        $perRequest = max(1, (int) ($this->config['advanced']['upload']['max_files_per_request'] ?? count($files)));

        $assets = [];
        foreach (array_chunk($files, $perRequest) as $chunk) {
            try {
                array_push($assets, ...$this->uploadRequest($chunk, 'Batch upload'));
            } catch (TinyPeexiException $e) {
                if ($assets === []) {
                    throw $e;
                }

                throw new PartialUploadException(
                    $e->getMessage().' '.count($assets).' of '.count($files).' files were stored before this.',
                    $e->status(),
                    $assets,
                    $e
                );
            }
        }

        return $assets;
    }

    /**
     * Send one upload request. TinyPeexi stores all of its files or none.
     *
     * @param array<int, string|UploadedFile> $files
     * @return array<int, AssetDto>
     */
    protected function uploadRequest(array $files, string $action, string $field = 'files[]'): array
    {
        $parts = array_map(fn ($file) => $this->filePart($file), $files);

        $response = $this->send(function (PendingRequest $http) use ($parts, $field) {
            foreach ($parts as [$contents, $filename]) {
                $http->attach($field, $contents, $filename);
            }

            return $http->post('/v1/assets');
        }, self::RETRY_UPLOAD, $action);

        if ($response->failed()) {
            throw TinyPeexiException::fromResponse($action, $response);
        }

        //TinyPeexi answers with a list, one item per file, even for one file.
        $data = $response->json();
        $items = is_array($data) && (isset($data['sha256']) || isset($data['sha'])) ? [$data] : $data;
        if (!is_array($items) || count($items) !== count($files)) {
            $got = is_array($items) ? count($items) : 'no';
            throw new TinyPeexiException("{$action} failed: TinyPeexi answered with {$got} assets for ".count($files).' files.', $response->status());
        }

        return array_map(fn ($item) => AssetDto::fromApi((array) $item), array_values($items));
    }

    /**
     * @return array{0: string, 1: string} [contents, file name]
     */
    protected function filePart(string|UploadedFile $file): array
    {
        if ($file instanceof UploadedFile) {
            return [(string) file_get_contents((string) $file->getRealPath()), $file->getClientOriginalName()];
        }

        if (!is_file($file)) {
            throw new TinyPeexiException("File not found at path: {$file}");
        }

        return [(string) file_get_contents($file), basename($file)];
    }

    /**
     * Delete one upload: its file reference, variants and quality data.
     * Another upload of the same file is left alone, and shared storage
     * isn't necessarily erased at once.
     *
     * Pass the upload's asset id. Without it, TinyPeexi can only tell which
     * upload is meant when the file was uploaded once.
     *
     * @return bool True; anything else throws.
     * @throws AmbiguousAssetException The file was uploaded more than once and no asset id was given.
     * @throws TinyPeexiException
     */
    public function delete(string $sha): bool
    {
        if (func_num_args() > 1) {
            throw new \InvalidArgumentException('Use deleteReference($sha, $assetId) for a selected upload.');
        }

        return $this->deleteReference($sha);
    }

    public function deleteReference(string|AssetDto $sha, ?string $assetId = null): bool
    {
        [$sha, $assetId] = $this->reference($sha, $assetId);
        $query = $assetId !== null ? '?'.http_build_query(['asset_id' => $assetId]) : '';

        $response = $this->send(fn (PendingRequest $http) => $http->delete("/v1/assets/{$sha}{$query}"), self::RETRY_SAFE, 'Delete');

        if ($response->status() === 409) {
            throw new AmbiguousAssetException(
                "Delete failed (HTTP 409): this file was uploaded more than once. Pass the upload's asset id: deleteReference(\$sha, \$assetId).",
                409
            );
        }

        if ($response->failed()) {
            throw TinyPeexiException::fromResponse('Delete', $response);
        }

        return true;
    }

    /**
     * Start building a variant for a specific asset.
     *
     * @param string|AssetDto $sha The original asset's SHA, or the asset itself
     * @param string|null $assetId The upload to make it from (AssetDto::$id)
     */
    public function variant(string $sha): VariantBuilder
    {
        if (func_num_args() > 1) {
            throw new \InvalidArgumentException('Use variantForAsset($sha, $assetId) for a selected upload.');
        }

        return $this->variantForAsset($sha);
    }

    public function variantForAsset(string|AssetDto $sha, ?string $assetId = null): VariantBuilder
    {
        [$sha, $assetId, $tenant] = $this->reference($sha, $assetId);

        return new VariantBuilder($this, $sha, $this->config, $assetId, $tenant);
    }

    /**
     * The URL of the original file, as uploaded.
     */
    public function originalUrl(string|AssetDto $sha, ?string $assetId = null): string
    {
        [$sha, $assetId, $tenant] = $this->reference($sha, $assetId);

        return $this->deliveryUrl($sha, 'original', $assetId, [], $tenant);
    }

    /**
     * A thumbnail's URL. Use it straight after uploading: until the
     * thumbnail is ready, TinyPeexi serves a smaller ready size or the original.
     */
    public function thumbnailUrl(string|AssetDto $sha, ?string $assetId = null, int $width = 120, string $format = 'webp'): string
    {
        [$sha, $assetId, $tenant] = $this->reference($sha, $assetId);

        return $this->deliveryUrl($sha, VariantBuilder::basicName($width, $format), $assetId, [], $tenant);
    }

    /**
     * A public delivery URL: {delivery_url}/m/{tenant}/{sha}/{name}, with
     * the upload's asset id and any other selector in the query.
     *
     * @param array<string, string|null> $query
     */
    public function deliveryUrl(string $sha, string $name, ?string $assetId = null, array $query = [], ?string $tenant = null): string
    {
        $baseUrl = rtrim($this->config['delivery_url'] ?? $this->config['api_url'] ?? 'http://localhost:8080', '/');
        $tenant ??= $this->config['tenant_slug'] ?? 'dev';
        $query = array_filter(['asset_id' => $assetId] + $query, fn ($value) => $value !== null && $value !== '');

        return "{$baseUrl}/m/{$tenant}/{$sha}/{$name}".($query !== [] ? '?'.http_build_query($query) : '');
    }

    /**
     * The sha, asset id and tenant from a sha or an AssetDto. An asset id
     * passed explicitly wins.
     *
     * @return array{0: string, 1: ?string, 2: ?string}
     */
    protected function reference(string|AssetDto $sha, ?string $assetId): array
    {
        if ($sha instanceof AssetDto) {
            return [$sha->sha, $assetId ?? $sha->id, $sha->tenant];
        }

        return [$sha, $assetId, null];
    }

    /**
     * Get the raw configuration array
     */
    public function getConfig(): array
    {
        return $this->config;
    }

    /**
     * Ask TinyPeexi to make one variant. Called by the VariantBuilder. Its
     * parameters go in the query string, which is where TinyPeexi reads them.
     */
    public function requestVariant(array $payload): void
    {
        $this->postVariant('/v1/variants', $payload, 'Variant generation');
    }

    /** Metadata API; existing void overrides remain loadable and are still called. */
    public function requestVariantResult(array $payload): ?Response
    {
        if ((new \ReflectionMethod($this, 'requestVariant'))->getDeclaringClass()->getName() !== self::class) {
            $this->requestVariant($payload);

            return null;
        }

        return $this->postVariant('/v1/variants', $payload, 'Variant generation');
    }

    /**
     * Ask TinyPeexi to make several widths. Called by the VariantBuilder.
     */
    public function requestBatchVariant(array $payload): void
    {
        $this->postVariant('/v1/variants/batch', $payload, 'Batch variant generation');
    }

    /** Metadata API; a legacy transport override cannot fabricate response headers. */
    public function requestBatchVariantResult(array $payload): ?Response
    {
        if ((new \ReflectionMethod($this, 'requestBatchVariant'))->getDeclaringClass()->getName() !== self::class) {
            $this->requestBatchVariant($payload);

            return null;
        }

        return $this->postVariant('/v1/variants/batch', $payload, 'Batch variant generation');
    }

    protected function postVariant(string $uri, array $payload, string $action): Response
    {
        $query = http_build_query($payload);
        $response = $this->send(fn (PendingRequest $http) => $http->post("{$uri}?{$query}"), self::RETRY_SAFE, $action);

        if ($response->status() === 409) {
            throw new AmbiguousAssetException("{$action} failed (HTTP 409): this file was uploaded more than once. Pass the upload's asset id: TinyPeexi::variantForAsset(\$sha, \$assetId).", 409);
        }

        if ($response->failed()) {
            throw TinyPeexiException::fromResponse($action, $response);
        }

        return $response;
    }
}
