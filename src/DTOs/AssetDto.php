<?php

namespace Tekkenking\TinyPeexi\DTOs;

use Tekkenking\TinyPeexi\Exceptions\TinyPeexiException;

/**
 * One uploaded file, as TinyPeexi stored it.
 *
 * The same file uploaded twice gets the same $sha but a new $id: keep the
 * $id, and pass it to variantForAsset(), deleteReference() and the URL methods, so they act
 * on this upload and not another one of the same file.
 */
class AssetDto implements \JsonSerializable
{
    /** The file's SHA-256, which names it in every URL. */
    public string $sha;

    /** This upload's own id (a UUID). */
    public ?string $id;

    /** The tenant that owns the upload. */
    public ?string $tenant;

    /**
     * 'queued' for an image: it is stored, and its thumbnails are being made.
     * 'completed' for any other file. Neither means the upload failed.
     */
    public ?string $status;

    /** TinyPeexi's internal storage key. Rarely needed. */
    public ?string $origKey;

    public function __construct(
        string $sha,
        ?string $id = null,
        ?string $tenant = null,
        ?string $status = null,
        ?string $origKey = null,
    ) {
        $this->sha = $sha;
        $this->id = $id;
        $this->tenant = $tenant;
        $this->status = $status;
        $this->origKey = $origKey;
    }

    /**
     * From one item of the upload response.
     *
     * @param array<string, mixed> $data
     */
    public static function fromApi(array $data): self
    {
        $sha = $data['sha256'] ?? $data['sha'] ?? null;
        if (!is_string($sha) || $sha === '') {
            throw new TinyPeexiException('TinyPeexi returned an upload without its sha256.');
        }

        $text = fn (string $key): ?string => is_scalar($data[$key] ?? null) ? (string) $data[$key] : null;

        return new self($sha, $text('id'), $text('tenant'), $text('status'), $text('orig_key'));
    }

    /** An image whose thumbnails are still being made. */
    public function isQueued(): bool
    {
        return $this->status === 'queued';
    }

    /**
     * @return array{sha: string, id: ?string, tenant: ?string, status: ?string, origKey: ?string}
     */
    public function toArray(): array
    {
        return [
            'sha' => $this->sha,
            'id' => $this->id,
            'tenant' => $this->tenant,
            'status' => $this->status,
            'origKey' => $this->origKey,
        ];
    }
    /** Preserve the original JSON shape; toArray() explicitly opts in to receipt metadata. */
    public function jsonSerialize(): array
    {
        return ['sha' => $this->sha];
    }
}
