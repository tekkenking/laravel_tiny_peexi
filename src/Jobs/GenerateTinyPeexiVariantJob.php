<?php

namespace Tekkenking\TinyPeexi\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Tekkenking\TinyPeexi\Services\TinyPeexiClient;

class GenerateTinyPeexiVariantJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public string $sha;
    public array $params;

    /** The upload to make the variant from. Null for jobs queued before it existed. */
    public ?string $assetId = null;

    /**
     * Create a new job instance.
     *
     * @param string $sha
     * @param array $params E.g. ['w' => 800, 'h' => 900]
     * @param string|null $assetId The upload's asset id (AssetDto::$id)
     */
    public function __construct(string $sha, array $params, ?string $assetId = null)
    {
        $this->sha = $sha;
        $this->params = $params;
        $this->assetId = $assetId;
    }

    /**
     * Execute the job.
     */
    public function handle(TinyPeexiClient $client): void
    {
        $builder = $this->assetId === null
            ? $client->variant($this->sha)
            : $client->variantForAsset($this->sha, $this->assetId);

        foreach ($this->params as $key => $value) {
            $builder->setRawParam($key, $value);
        }

        $builder->generate();
    }
}
