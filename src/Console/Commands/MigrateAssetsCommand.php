<?php

namespace Tekkenking\TinyPeexi\Console\Commands;

use Illuminate\Console\Command;
use Symfony\Component\Finder\Finder;
use Tekkenking\TinyPeexi\Jobs\GenerateTinyPeexiVariantJob;
use Tekkenking\TinyPeexi\DTOs\AssetDto;
use Tekkenking\TinyPeexi\Exceptions\PartialUploadException;
use Tekkenking\TinyPeexi\Services\TinyPeexiClient;

class MigrateAssetsCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'tinypeexi:migrate 
                            {--path= : Pipe-separated paths} 
                            {--ext= : Pipe-separated extensions (e.g. jpg|png)} 
                            {--starts-with= : Pipe-separated prefixes} 
                            {--variants= : Pipe-separated variant dimensions (e.g. w800,h900|w200)}
                            {--batch=50 : Number of files to upload per request}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Migrate existing local assets to TinyPeexi (with idempotency via CSV and queued variant jobs)';

    protected string $csvPath = 'tinypeexi_migration_results.csv';

    /**
     * Execute the console command.
     */
    public function handle(TinyPeexiClient $client)
    {
        $paths = $this->parsePipeOption($this->option('path'));
        if (empty($paths)) {
            $this->error('Please provide at least one --path');
            return 1;
        }

        $variantConfigs = $this->parseVariants($this->option('variants'));
        $batchSize = max(1, (int) $this->option('batch'));

        // Idempotency: files already in the CSV are skipped.
        $this->info("Initializing state tracker...");
        $processedFiles = $this->loadProcessedFiles();
        $this->info("Found " . count($processedFiles) . " previously processed files.");

        $csvHandle = $this->openTracker(count($processedFiles) === 0);
        if ($csvHandle === null) {
            return 1;
        }

        $this->info("Scanning directories...");
        [$batch, $totalUploaded, $totalFailed, $totalSkipped] = [[], 0, 0, 0];

        foreach ($this->filesToMigrate($paths) as $realPath) {
            if (isset($processedFiles[$realPath])) {
                $totalSkipped++;
                continue;
            }

            $batch[] = $realPath;
            if (count($batch) >= $batchSize) {
                $this->processBatch($client, $batch, $variantConfigs, $csvHandle, $totalUploaded, $totalFailed);
                $batch = [];
            }
        }

        if (count($batch) > 0) {
            $this->processBatch($client, $batch, $variantConfigs, $csvHandle, $totalUploaded, $totalFailed);
        }

        fclose($csvHandle);

        $this->newLine();
        $this->info("Migration completed.");
        $this->table(['Uploaded', 'Skipped', 'Failed'], [[$totalUploaded, $totalSkipped, $totalFailed]]);

        return 0;
    }

    /**
     * Open the CSV that records each migrated file, writing its header
     * when it is new.
     *
     * @return resource|null
     */
    protected function openTracker(bool $nothingProcessed)
    {
        $csvAbsolutePath = storage_path('app/' . $this->csvPath);

        if (!is_dir(dirname($csvAbsolutePath))) {
            mkdir(dirname($csvAbsolutePath), 0755, true);
        }

        $csvHandle = fopen($csvAbsolutePath, 'a');
        if ($csvHandle === false) {
            $this->error("Failed to open CSV for writing: {$csvAbsolutePath}");
            return null;
        }

        if ($nothingProcessed && filesize($csvAbsolutePath) === 0) {
            fputcsv($csvHandle, ['Original name', 'Sha name', 'Time of success', 'Asset id']);
        }

        return $csvHandle;
    }

    /**
     * Every file under the paths with one of the --ext extensions and, when
     * given, one of the --starts-with prefixes.
     *
     * @return \Generator<int, string>
     */
    protected function filesToMigrate(array $paths): \Generator
    {
        $finder = (new Finder())->files()->in($paths);

        foreach ($this->parsePipeOption($this->option('ext')) as $ext) {
            // Ignore the dot if users provided .jpg
            $finder->name('*.' . ltrim($ext, '.'));
        }

        $prefixes = $this->parsePipeOption($this->option('starts-with'));

        foreach ($finder as $file) {
            $matches = $prefixes === [] || array_filter($prefixes, fn ($prefix) => str_starts_with($file->getFilename(), $prefix)) !== [];
            if ($matches) {
                yield $file->getRealPath();
            }
        }
    }

    protected function processBatch(
        TinyPeexiClient $client,
        array $batchPaths,
        array $variantConfigs,
        $csvHandle,
        int &$totalUploaded,
        int &$totalFailed
    ) {
        $this->info("Uploading batch of " . count($batchPaths) . " files...");

        try {
            $uploadedAssets = $client->uploadMany($batchPaths);
        } catch (PartialUploadException $e) {
            //Those stored before the failure are recorded, so a re-run skips them.
            $this->error("Upload batch failed part way: " . $e->getMessage());
            $this->recordUploads($e->uploaded, $batchPaths, $variantConfigs, $csvHandle);
            $totalUploaded += count($e->uploaded);
            $totalFailed += count($batchPaths) - count($e->uploaded);

            return;
        } catch (\Exception $e) {
            $this->error("Upload batch failed: " . $e->getMessage());
            $totalFailed += count($batchPaths);

            return;
        }

        $this->recordUploads($uploadedAssets, $batchPaths, $variantConfigs, $csvHandle);
        $totalUploaded += count($uploadedAssets);
    }

    /**
     * Record each stored file in the CSV, and queue its variants with the
     * upload's asset id. TinyPeexi returns the files in the order sent.
     *
     * @param array<int, AssetDto> $assets
     */
    protected function recordUploads(array $assets, array $batchPaths, array $variantConfigs, $csvHandle): void
    {
        foreach ($assets as $index => $assetDto) {
            fputcsv($csvHandle, [
                $batchPaths[$index] ?? null,
                $assetDto->sha,
                now()->toDateTimeString(),
                $assetDto->id,
            ]);

            foreach ($variantConfigs as $params) {
                GenerateTinyPeexiVariantJob::dispatch($assetDto->sha, $params, $assetDto->id);
            }
        }
    }

    protected function parsePipeOption(?string $option): array
    {
        if (empty($option)) {
            return [];
        }
        $parts = explode('|', $option);
        return array_values(array_filter(array_map('trim', $parts)));
    }

    protected function parseVariants(?string $variantsOpt): array
    {
        $configs = [];
        if (empty($variantsOpt)) {
            return $configs;
        }

        $parts = explode('|', $variantsOpt);
        foreach ($parts as $part) {
            $config = [];
            $dims = explode(',', $part);
            foreach ($dims as $dim) {
                $dim = trim($dim);
                if (str_starts_with($dim, 'w')) {
                    $config['w'] = (int) substr($dim, 1);
                } elseif (str_starts_with($dim, 'h')) {
                    $config['h'] = (int) substr($dim, 1);
                }
            }
            if (!empty($config)) {
                $configs[] = $config;
            }
        }
        return $configs;
    }

    protected function loadProcessedFiles(): array
    {
        $processed = [];
        $csvAbsolutePath = storage_path('app/' . $this->csvPath);

        if (file_exists($csvAbsolutePath)) {
            $handle = fopen($csvAbsolutePath, 'r');
            if ($handle !== false) {
                // Skip header
                $header = fgetcsv($handle);
                while (($data = fgetcsv($handle)) !== false) {
                    if (isset($data[0])) {
                        $processed[$data[0]] = true; // Memory efficient boolean storage
                    }
                }
                fclose($handle);
            }
        }

        return $processed;
    }
}
