<?php

namespace Tekkenking\TinyPeexi\DTOs;

/**
 * Several widths TinyPeexi accepted to make in one batch. Accepting them
 * doesn't mean they are ready.
 */
class VariantBatchDto
{
    /**
     * @param array<int, int> $enqueued The widths accepted.
     * @param array<int, string>|null $variantNames The names TinyPeexi gave them, or null
     *        when it left them out (it does for a very large batch).
     * @param array<int, string> $urls Each width's delivery URL.
     */
    public function __construct(
        public bool $ok,
        public string $sha,
        public ?string $assetId,
        public string $format,
        public array $enqueued,
        public ?string $batchId,
        public ?array $variantNames,
        public array $urls,
    ) {
    }

    /**
     * One width's delivery URL, or null when that width wasn't in the batch.
     */
    public function url(int $width): ?string
    {
        return $this->urls[$width] ?? null;
    }
}
