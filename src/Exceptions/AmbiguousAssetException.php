<?php

namespace Tekkenking\TinyPeexi\Exceptions;

/**
 * The same file was uploaded more than once, so its hash alone doesn't say
 * which upload is meant (HTTP 409). Pass the upload's asset id, from
 * AssetDto::$id, and the request will work.
 */
class AmbiguousAssetException extends TinyPeexiException
{
}
