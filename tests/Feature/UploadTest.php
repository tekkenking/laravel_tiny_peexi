<?php

namespace Tekkenking\TinyPeexi\Tests\Feature;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tekkenking\TinyPeexi\DTOs\AssetDto;
use Tekkenking\TinyPeexi\Exceptions\PartialUploadException;
use Tekkenking\TinyPeexi\Exceptions\TinyPeexiException;
use Tekkenking\TinyPeexi\Facades\TinyPeexi;
use Tekkenking\TinyPeexi\Tests\TestCase;

class UploadTest extends TestCase
{
    public function test_upload_returns_every_field_of_the_reference(): void
    {
        Http::fake(['api.tinypeexi.test/v1/assets' => Http::response([$this->assetItem(7)])]);

        $asset = TinyPeexi::upload($this->tempFile());

        $this->assertSame(str_repeat('7', 64), $asset->sha);
        $this->assertSame('11111111-2222-4333-8444-000000000007', $asset->id);
        $this->assertSame('acme', $asset->tenant);
        $this->assertSame('queued', $asset->status);
        $this->assertSame('acme/originals/7', $asset->origKey);
        $this->assertTrue($asset->isQueued());

        Http::assertSent(function (Request $request) {
            return $request->method() === 'POST'
                && $request->url() === 'https://api.tinypeexi.test/v1/assets'
                && $request->hasHeader('Authorization', 'Bearer test-key')
                && $request->hasFile('file', 'jpeg-bytes', 'photo.jpg');
        });
    }

    public function test_a_document_is_completed_not_queued(): void
    {
        Http::fake(['*' => Http::response([$this->assetItem(2, 'completed')])]);

        $asset = TinyPeexi::upload($this->tempFile('report.pdf'));

        $this->assertSame('completed', $asset->status);
        $this->assertFalse($asset->isQueued());
    }

    public function test_the_old_constructor_still_works(): void
    {
        $asset = new AssetDto('abc');

        $this->assertSame('abc', $asset->sha);
        $this->assertNull($asset->id);
        $this->assertSame(['sha' => 'abc', 'id' => null, 'tenant' => null, 'status' => null, 'origKey' => null], $asset->toArray());
    }

    public function test_upload_many_sends_ten_files_per_request_and_keeps_the_order(): void
    {
        config()->set('tinypeexi.advanced.upload.max_files_per_request', 10);
        $n = 0;
        Http::fake(function (Request $request) use (&$n) {
            $items = [];
            foreach ($request->data() as $part) {
                $items[] = $this->assetItem(++$n);
            }

            return Http::response($items);
        });

        $files = array_map(fn ($i) => $this->tempFile("p{$i}.jpg", "bytes-{$i}"), range(1, 23));
        $assets = TinyPeexi::uploadMany($files);

        $this->assertCount(23, $assets);
        $this->assertSame('11111111-2222-4333-8444-000000000023', $assets[22]->id);
        Http::assertSentCount(3);
        Http::assertSent(fn (Request $r) => count($r->data()) === 3 && $r->hasFile('files[]', 'bytes-21', 'p21.jpg'));
    }

    public function test_a_later_failed_request_says_which_files_were_stored(): void
    {
        config()->set('tinypeexi.advanced.upload.max_files_per_request', 10);
        Http::fakeSequence('api.tinypeexi.test/*')
            ->push(array_map(fn ($i) => $this->assetItem($i), range(1, 10)))
            ->push('Asset quota exceeded', 402);

        $files = array_map(fn ($i) => $this->tempFile("q{$i}.jpg"), range(1, 12));

        try {
            TinyPeexi::uploadMany($files);
            $this->fail('A PartialUploadException was expected.');
        } catch (PartialUploadException $e) {
            $this->assertCount(10, $e->uploaded);
            $this->assertSame(402, $e->status());
            $this->assertStringContainsString('Asset quota exceeded', $e->getMessage());
            $this->assertStringContainsString('10 of 12 files were stored', $e->getMessage());
        }
    }

    public function test_an_answer_for_the_wrong_number_of_files_throws(): void
    {
        Http::fake(['*' => Http::response([$this->assetItem(1)])]);

        $this->expectException(TinyPeexiException::class);
        $this->expectExceptionMessage('answered with 1 assets for 2 files');

        TinyPeexi::uploadMany([$this->tempFile('a.jpg'), $this->tempFile('b.jpg')]);
    }

    public function test_a_refusal_keeps_its_status_and_plain_text_reason_and_is_not_retried(): void
    {
        Http::fake(['*' => Http::response('unsupported file type: text/x-php', 415)]);

        try {
            TinyPeexi::upload($this->tempFile('x.php'));
            $this->fail('A TinyPeexiException was expected.');
        } catch (TinyPeexiException $e) {
            $this->assertSame(415, $e->status());
            $this->assertSame('Upload failed (HTTP 415): unsupported file type: text/x-php', $e->getMessage());
        }

        Http::assertSentCount(1);
    }

    public function test_an_upload_is_retried_when_tinypeexi_asks_for_it(): void
    {
        Http::fakeSequence('api.tinypeexi.test/*')
            ->push('Content reservation changed; retry upload', 503)
            ->push([$this->assetItem(3)]);

        $this->assertSame(str_repeat('3', 64), TinyPeexi::upload($this->tempFile())->sha);
        Http::assertSentCount(2);
    }

    public function test_a_lost_upload_is_not_sent_again(): void
    {
        $calls = 0;
        Http::fake(function () use (&$calls) {
            $calls++;
            throw new ConnectionException('Operation timed out');
        });

        try {
            TinyPeexi::upload($this->tempFile());
            $this->fail('A TinyPeexiException was expected.');
        } catch (TinyPeexiException $e) {
            $this->assertSame(0, $e->status());
            $this->assertStringContainsString('could not be reached', $e->getMessage());
        }

        //It may have been stored; sending it again could store it twice.
        $this->assertSame(1, $calls);
    }

    public function test_a_missing_file_is_refused_before_any_request(): void
    {
        Http::fake();

        $this->expectExceptionMessage('File not found at path: /no/such/file.jpg');

        try {
            TinyPeexi::upload('/no/such/file.jpg');
        } finally {
            Http::assertNothingSent();
        }
    }
}
