<?php

namespace Tekkenking\TinyPeexi\Tests;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Orchestra\Testbench\TestCase as Orchestra;
use Tekkenking\TinyPeexi\TinyPeexiServiceProvider;

abstract class TestCase extends Orchestra
{
    public const SHA = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

    public const ASSET_ID = '11111111-2222-4333-8444-555555555555';

    protected function getPackageProviders($app): array
    {
        return [TinyPeexiServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('tinypeexi.api_url', 'https://api.tinypeexi.test');
        $app['config']->set('tinypeexi.delivery_url', 'https://cdn.tinypeexi.test');
        $app['config']->set('tinypeexi.tenant_slug', 'acme');
        $app['config']->set('tinypeexi.api_key', 'test-key');
        $app['config']->set('tinypeexi.advanced.retry_delay', 0);
    }

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    /**
     * One upload item, exactly as TinyPeexi's upload handler returns it.
     *
     * @return array<string, string>
     */
    protected function assetItem(int $n = 1, string $status = 'queued'): array
    {
        return [
            'id' => sprintf('11111111-2222-4333-8444-%012d', $n),
            'tenant' => 'acme',
            'sha256' => str_repeat(dechex($n % 16), 64),
            'status' => $status,
            'orig_key' => "acme/originals/{$n}",
        ];
    }

    /**
     * A real file on disk to upload.
     */
    protected function tempFile(string $name = 'photo.jpg', string $contents = 'jpeg-bytes'): string
    {
        $dir = sys_get_temp_dir().'/tinypeexi-tests-'.getmypid();
        @mkdir($dir, 0777, true);
        file_put_contents("{$dir}/{$name}", $contents);

        return "{$dir}/{$name}";
    }

    /**
     * The query string of a recorded request, as an array.
     *
     * @return array<string, mixed>
     */
    protected function queryOf(Request $request): array
    {
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

        return $query;
    }
}
