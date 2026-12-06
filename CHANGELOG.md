# Changelog

All notable changes to `tekkenking/tinypeexi` are documented here.

## [Unreleased]

## [2.0.0] - 2026-12-07

**Requires Laravel 12 or 13, on PHP 8.2 or later.** Laravel 8 to 11 have reached end of life, and Composer now refuses to install them because of their unpatched security advisories. Apps on them stay on 1.1.1. Because of this, the release is 2.0.0.

Upload references: every call can now say which upload of a file it means, as TinyPeexi requires once the same file is uploaded more than once.

### Added

- **The whole upload reference.** `AssetDto` now has `id` (the upload's own id), `tenant`, `status` (`queued` for an image, `completed` for any other file) and `origKey`, alongside `sha`. `new AssetDto($sha)` still works.
- **Asset ids everywhere.** `variant()`, `delete()`, `originalUrl()` and `thumbnailUrl()` take the `AssetDto`, or a sha and an asset id. The builder has `forAsset()`, the `tinypeexi()` helper a third `$assetId` argument, and `GenerateTinyPeexiVariantJob` an `$assetId` parameter. Delivery URLs carry `?asset_id=`.
- **`originalUrl()` and `thumbnailUrl()`** build an upload's original and thumbnail URLs without a request.
- **The variant's real name.** `generate()` reads `X-Variant-Name` and `X-Variant-ID`. Advanced transforms are named `w{width}-{id}.{ext}`, and `VariantDto` gains `assetId` and `variantId`.
- **`batchResult()`** returns a `VariantBatchDto` with `ok`, `sha`, `assetId`, `format`, `enqueued`, `batchId`, `variantNames` and each width's URL. `batch()` still returns nothing.
- **Clear errors.** `TinyPeexiException::status()` gives the HTTP status, and the message carries TinyPeexi's plain-text reason. `AmbiguousAssetException` (409) says to pass the asset id. `PartialUploadException` lists the files `uploadMany()` stored before a later request failed.
- **Tests and CI**, on Laravel 12 and 13.

### Fixed

- **`uploadMany()` and `tinypeexi:migrate` with more than 10 files.** TinyPeexi refuses more than 10 files per request, so the migrate command's default batch of 50 always failed. Files are now sent 10 per request (`advanced.upload.max_files_per_request`).
- **Variants without a format.** TinyPeexi makes png when no format is sent, but the URL said `.webp`. `webp` is now sent, so the URL names the file that is made.
- **Retries.** On Laravel 9 and later, every failed request, even a refused upload or a 409, was sent three more times and then thrown as Laravel's `RequestException`. Now only a 429, 503, server error or lost connection is retried, an upload only when TinyPeexi stored nothing, and failures throw `TinyPeexiException`.
- **`url()` with no width** pointed at `original.webp`, which TinyPeexi doesn't serve. It now gives the original.
- **`batch()`** now sends the builder's other transforms, which apply to every width.
- **`tinypeexi:migrate`** records the files stored before a batch failed part way, so a re-run doesn't upload them twice. Its CSV gains an asset id column.
- Config and README URLs use `/m/`, TinyPeexi's delivery path. The README no longer lists `svg` as an output format.
