<?php

namespace Tekkenking\TinyPeexi\Exceptions;

use Exception;
use Illuminate\Http\Client\Response;

/**
 * A request to TinyPeexi failed. getCode() is the HTTP status, or 0 when
 * the server couldn't be reached.
 */
class TinyPeexiException extends Exception
{
    /**
     * The exception for a failed response: its status, and the server's
     * reason, which TinyPeexi sends as plain text.
     */
    public static function fromResponse(string $action, Response $response): static
    {
        $reason = trim($response->body());
        $message = "{$action} failed (HTTP {$response->status()})".($reason !== '' ? ": {$reason}" : '.');

        return new static($message, $response->status());
    }

    /**
     * The HTTP status, or 0 when the server couldn't be reached.
     */
    public function status(): int
    {
        return (int) $this->getCode();
    }
}
