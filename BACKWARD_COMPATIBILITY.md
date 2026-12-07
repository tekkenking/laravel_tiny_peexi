# Laravel 11 reference-support backport

This branch starts at `b7b1b03`, the SDK revision locked by SimpooBusiness. It backports upload references and canonical variant receipts from `4d1bf2f`, while retaining the legacy public method signatures and Laravel constraints. It is a compatibility release candidate, not a deployment or package publication.

Existing calls keep working: `upload($file)`, `uploadMany($files)`, `variant($sha)`, `delete($sha)`, DTO constructors, and the void variant transport hooks. Default multi-file uploads remain one request; explicitly set `advanced.upload.max_files_per_request` to opt into chunking and its `PartialUploadException` behavior. Single uploads retain the `file` multipart field; multiple uploads use `files[]`.

DTO JSON retains its previous shape. New receipt metadata is available on the DTO properties and through explicit `toArray()` calls. Persist the hash and asset ID together; persist tenant/provider where they can vary. Keeping the entire API response in the database is unnecessary.

```php
$asset = TinyPeexi::upload($file); // $asset->sha, id, tenant, status, origKey
$original = TinyPeexi::originalUrl($asset);
$thumbnail = TinyPeexi::thumbnailUrl($asset);
$variant = TinyPeexi::variantForAsset($asset)->width(200)->generate();
TinyPeexi::deleteReference($asset); // unlinks this upload only
```

Images acknowledged as `queued` have a stored original. The thumbnail URL serves an available fallback until its requested variant is ready; its actual Content-Type can differ during fallback. Upload status does not promise thumbnail completion. The original URL always names the original. Storage keys are opaque and are not delivery URLs.

Hash-only calls cannot identify one owner when several references share a hash. HTTP 409 remains an exception; the SDK never drops an explicit selector or retries without it. Existing hash-only records must be reconciled using verified ownership before destructive operations. This safety correction cannot be implemented by guessing an ID.

`requestVariant()` and `requestBatchVariant()` still return void. Applications needing response metadata can use the new `requestVariantResult()` and `requestBatchVariantResult()` hooks. An old void override is still invoked; it supplies no headers. `batchResult()` rejects such an override rather than inventing batch metadata. Batch requests retain the required SHA.

Verification uses fake HTTP, including queued receipts, old single-object responses, canonical names, reference-selected deletes, 409 refusals, legacy queued jobs and old subclass signatures. No provider calls or production data are used. See the consumer release report for exact runtime versions and the separate Laravel dependency advisory gate.
