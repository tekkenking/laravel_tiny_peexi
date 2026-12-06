<?php

namespace Tekkenking\TinyPeexi\Exceptions;

use Tekkenking\TinyPeexi\DTOs\AssetDto;

/**
 * uploadMany() sends at most max_files_per_request files per request. A
 * request after the first failed, so the files in $uploaded are stored and
 * the rest aren't. Delete the stored ones, or keep them and retry the rest.
 */
class PartialUploadException extends TinyPeexiException
{
    /**
     * @param array<int, AssetDto> $uploaded The files already stored, in the order given.
     */
    public function __construct(string $message, int $code, public array $uploaded, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}
