# 🖼️ TinyPeexi — Laravel Plugin for Lossless Media Service

> **Upload, transform, and deliver images from your Laravel app in minutes.**

TinyPeexi is a Laravel package that gives you a clean, fluent PHP API to interact with a self-hosted [aipeexi / Lossless Media Service](https://github.com/tekkenking/aipeexi) instance. Upload images, generate optimized variants, apply effects, create e-commerce product shots, and get CDN-ready delivery URLs — all without leaving your Laravel codebase.

---

## 📦 Installation

Requires **Laravel 12 or 13** on **PHP 8.2+**. On Laravel 10 or 11, stay on 1.1.1.

### 1. Require via Composer

```bash
composer require tekkenking/tinypeexi
```

### 2. Publish the Config File

```bash
php artisan vendor:publish --provider="Tekkenking\TinyPeexi\TinyPeexiServiceProvider"
```

This creates `config/tinypeexi.php` in your Laravel project.

### 3. Add Your Credentials to `.env`

```env
TINYPEEXI_API_URL=http://localhost:8080
TINYPEEXI_TENANT_SLUG=dev
TINYPEEXI_API_KEY=sk_live_your_api_key_here
```

**That's it.** You're ready to use TinyPeexi.

---

## 🚀 Quick Start

```php
use Tekkenking\TinyPeexi\Facades\TinyPeexi;

// Upload an image
$asset = TinyPeexi::upload($request->file('photo'));

// Save both: the same file uploaded twice has the same sha but a new id
$photo->update(['image_sha' => $asset->sha, 'image_asset_id' => $asset->id]);

// Generate a 400px wide WebP variant of this upload
$variant = TinyPeexi::variant($asset)   // or TinyPeexi::variant($sha, $assetId)
    ->resize(400)
    ->format('webp')
    ->quality(80)
    ->generate();

echo $variant->url();
// => https://media.example.com/m/acme/abc123.../w400.webp?asset_id=1111...
```

---

## 📖 Full API Reference

### Uploading Assets

#### Upload from a Form Request or a File Path

```php
$asset = TinyPeexi::upload($request->file('image'));
$asset = TinyPeexi::upload('/path/to/local/image.png');
```

`upload()` returns an `AssetDto`:

| Property | Example | Meaning |
|---|---|---|
| `$asset->sha` | `'a1b2c3…'` | The file's SHA-256. It names the file in every URL. |
| `$asset->id` | `'1111…-5555'` | This upload's own id. **Keep it with the sha.** |
| `$asset->tenant` | `'acme'` | The tenant that owns it. |
| `$asset->status` | `'queued'` | `'queued'` for an image (stored; thumbnails being made), `'completed'` for any other file. Neither means it failed. |
| `$asset->origKey` | `'acme/originals/…'` | TinyPeexi's internal storage key. Rarely needed. |

Why keep the id: uploading the same file twice gives the same `sha` but a new `id`. With only the sha, TinyPeexi can't tell which upload you mean, and `delete()` or a variant answers with a 409. Pass the id, or the `AssetDto` itself, to `variant()`, `delete()`, `originalUrl()` and `thumbnailUrl()`.

#### Uploading Multiple Files at Once

```php
$assets = TinyPeexi::uploadMany($request->file('gallery_images'));   // AssetDto[], in the order given
```

- TinyPeexi accepts at most 10 files per request, so `uploadMany()` sends any number in requests of 10 (`advanced.upload.max_files_per_request`).
- Each request is all-or-nothing. If a later one fails, a `PartialUploadException` says so, and `$e->uploaded` holds the files already stored:

```php
use Tekkenking\TinyPeexi\Exceptions\PartialUploadException;

try {
    $assets = TinyPeexi::uploadMany($files);
} catch (PartialUploadException $e) {
    foreach ($e->uploaded as $stored) {
        TinyPeexi::delete($stored);   // or keep them and retry the rest
    }
}
```

---

### 🎨 Blade & View Helpers

TinyPeexi includes a global helper function `tinypeexi()` to natively integrate into your views. Furthermore, the Variant builder automatically converts directly into a URL string when echoed, keeping your Blade templates incredibly clean.

#### 1. The Fluent Way (Cleanest)
You don't need to call `->url()`. Just echo the builder directly!

```html
<!-- Automatically outputs the URL string -->
<img src="{{ tinypeexi($product->image_sha)->resize(400)->format('webp') }}">

<img src="{{ tinypeexi($product->image_sha)->ecommerceVariant() }}">
```

#### 2. The Array Shorthand (Shortest)
Pass parameters dynamically if you prefer:

```html
<img src="{{ tinypeexi($product->image_sha, ['w' => 800, 'format' => 'webp']) }}">
```

#### 3. Using Config Presets
Instantly apply predefined transformations from your `tinypeexi.php` config:

```html
<img src="{{ tinypeexi($product->image_sha, 'thumbnail') }}">
```

#### Naming the upload
Pass the upload's asset id as the third argument, so the image comes from that upload:

```html
<img src="{{ tinypeexi($product->image_sha, ['w' => 400], $product->image_asset_id) }}">
```

Echoing a builder makes no request. Its URL uses the plain `w{width}.{format}` name, which is right for a width and format alone. For other transforms (blur, crop, canvas…), call `->generate()` and use its `url()`: TinyPeexi gives those variants their own name.

---

### Bulk Asset Migration

TinyPeexi includes a powerful Artisan command to migrate your existing local files into the Lossless Media Service. It is memory-safe, supports batching, queue-based variant generation, and uses a CSV file (`storage/app/tinypeexi_migration_results.csv`) for idempotency, meaning if the process dies, you can run the exact same command again and it will pick up right where it left off!

```bash
php artisan tinypeexi:migrate \
    --path="/var/www/uploads/2023|/var/www/uploads/2024" \
    --ext="jpg|png|webp" \
    --starts-with="product_|user_" \
    --variants="w800,h800|w200" \
    --batch=50
```

- `--path`: Pipe-separated list of directories to scan.
- `--ext`: Pipe-separated list of extensions to include.
- `--starts-with`: Optional pipe-separated list of filename prefixes to include.
- `--variants`: Optional pipe-separated list of variant dimensions to generate in the background (dispatches `GenerateTinyPeexiVariantJob`).
- `--batch`: Number of originals to upload per batch (default: 50). They are sent 10 per request, TinyPeexi's limit.

The CSV records each file's sha and its asset id, and the queued variant jobs carry the asset id. If a batch fails part way, the files stored before the failure are recorded, so a re-run doesn't upload them twice.

---

### Displaying an Image

```php
TinyPeexi::originalUrl($asset);                     // .../m/acme/{sha}/original?asset_id=...
TinyPeexi::thumbnailUrl($asset);                    // .../m/acme/{sha}/w120.webp?asset_id=...
TinyPeexi::thumbnailUrl($sha, $assetId, 300, 'jpeg'); // .../w300.jpg?asset_id=...
```

These make no request. Use the thumbnail URL straight after uploading: until the thumbnail is ready, TinyPeexi serves a smaller ready size or the original.

---

### Deleting Assets

```php
TinyPeexi::delete($asset);             // the AssetDto
TinyPeexi::delete($sha, $assetId);     // or its sha and asset id
```

- Returns `true` (TinyPeexi answers 204). Anything else throws a `TinyPeexiException` with the HTTP status and TinyPeexi's reason.
- It removes that one upload, with its variants. Another upload of the same file is left alone, and shared storage isn't necessarily erased at once.
- Without the asset id, TinyPeexi can only tell which upload you mean when the file was uploaded once. Otherwise it answers 409, and an `AmbiguousAssetException` is thrown. It is never retried.

---

### Generating Variants

The heart of TinyPeexi is the **fluent Variant Builder**. You start with `TinyPeexi::variant($asset)` (or `TinyPeexi::variant($sha, $assetId)`) and chain methods to describe the transformation you want.

`generate()` asks TinyPeexi to make the variant and returns a `VariantDto`:

```php
$variant->name;        // 'w800.jpg', or 'w800-<id>.webp' for advanced transforms
$variant->url();       // its delivery URL, with the asset id
$variant->assetId;     // the upload it was made from
$variant->variantId;   // TinyPeexi's id for this transform
```

- TinyPeexi accepts the job and answers at once: **accepted isn't ready.** Until it is, the URL serves a smaller ready size or the original.
- The name comes from TinyPeexi. A width and format alone give `w800.webp`; any other transform gives `w800-<id>.webp`. Always use `$variant->url()`; don't build the name yourself.
- With no `format()`, `webp` is sent. (TinyPeexi's own default is png.)

#### Basic Resize

```php
$variant = TinyPeexi::variant($sha)
    ->resize(800)
    ->format('jpeg')
    ->quality(85)
    ->generate();

echo $variant->url();
```

#### Resize with Exact Dimensions

```php
$variant = TinyPeexi::variant($sha)
    ->resize(800, 600)    // width, height
    ->fit('cover')        // crop to fill
    ->generate();
```

#### Available Fit Modes

| Mode      | Behavior                                           |
|-----------|----------------------------------------------------|
| `cover`   | Crop to fill exact dimensions                      |
| `contain` | Fit within dimensions, letterbox if needed          |
| `fill`    | Stretch to exact dimensions (may distort)           |
| `inside`  | Fit inside, never upscale **(default)**             |
| `outside` | Fit outside, may upscale to cover                   |

#### Retina / HiDPI Support

```php
$variant = TinyPeexi::variant($sha)
    ->resize(400)
    ->dpr(2.0)    // Outputs 800px wide for retina displays
    ->generate();
```

---

### Cropping

#### Smart Crop

```php
$variant = TinyPeexi::variant($sha)
    ->resize(400, 400)
    ->fit('cover')
    ->crop('face')        // AI-powered face detection crop
    ->generate();
```

#### Available Crop Positions

| Position     | Description                          |
|--------------|--------------------------------------|
| `center`     | Center of image **(default)**        |
| `top`        | Top edge                             |
| `bottom`     | Bottom edge                          |
| `left`       | Left edge                            |
| `right`      | Right edge                           |
| `topleft`    | Top-left corner                      |
| `topright`   | Top-right corner                     |
| `bottomleft` | Bottom-left corner                   |
| `bottomright`| Bottom-right corner                  |
| `face`       | AI face detection (Pro tier)         |
| `entropy`    | Smart crop using entropy analysis    |
| `attention`  | Smart crop using saliency/attention  |

#### Manual Crop Rectangle

```php
$variant = TinyPeexi::variant($sha)
    ->cropRect(100, 50, 600, 400) // x, y, width, height
    ->generate();
```

#### Auto-Trim Whitespace

```php
$variant = TinyPeexi::variant($sha)
    ->trim(25) // threshold 0-255
    ->generate();
```

---

### Orientation

```php
// Rotate 90 degrees clockwise
$variant = TinyPeexi::variant($sha)
    ->rotate(90)
    ->generate();

// Flip horizontally (mirror)
$variant = TinyPeexi::variant($sha)
    ->flip('h')
    ->generate();

// Auto-fix EXIF orientation
$variant = TinyPeexi::variant($sha)
    ->autoOrient()
    ->generate();
```

| Rotate Values | Flip Values                          |
|---------------|--------------------------------------|
| `0`, `90`, `180`, `270`, `-90` | `h` (horizontal), `v` (vertical), `both` |

---

### Effects

```php
$variant = TinyPeexi::variant($sha)
    ->resize(800)
    ->blur(5.0)           // Gaussian blur (0.3 - 1000.0)
    ->sharpen(1.5)        // Sharpen (0.5 - 10.0)
    ->brightness(1.2)     // Brightness (0.1 - 10.0)
    ->contrast(1.1)       // Contrast (0.1 - 10.0)
    ->saturation(1.5)     // Saturation (0.0 - 2.0)
    ->generate();
```

#### Grayscale

```php
$variant = TinyPeexi::variant($sha)
    ->grayscale()
    ->format('jpeg')
    ->generate();
```

---

### E-Commerce Product Images

This is where TinyPeexi really shines. Creating uniform, professional product images is a single method call.

#### Using the Fluent Builder

```php
$variant = TinyPeexi::variant($sha)
    ->format('jpeg')
    ->ecommerce()          // Flag as e-commerce operation
    ->canvas(1024)         // 1024×1024 square canvas
    ->resize(800)          // Product fits within 800px
    ->pad(40)              // 40px breathing room
    ->background('white')  // Clean white background
    ->quality(90)
    ->generate();

echo $variant->url();
// => https://media.example.com/m/acme/abc123.../w800.jpg?asset_id=...
```

#### Using the Shorthand Helper

If you use the same e-commerce settings repeatedly, use the shorthand:

```php
$variant = TinyPeexi::variant($sha)->ecommerceVariant();
// Uses defaults from config: canvas=1024, pad=40, bg=white, jpeg, q=85
```

#### Custom E-Commerce Settings

```php
$variant = TinyPeexi::variant($sha)->ecommerceVariant(
    canvasSize: 800,
    padding: 20,
    background: 'transparent',
    format: 'png',
    quality: 100,
);
```

#### With AI Background Removal

```php
$variant = TinyPeexi::variant($sha)
    ->removeBg()           // Remove background via AI
    ->canvas(1024)
    ->pad(40)
    ->background('white')
    ->format('jpeg')
    ->quality(90)
    ->generate();
```

---

### Watermarks

#### Image Watermark

```php
// First, upload your watermark image (do this once)
$watermark = TinyPeexi::upload('/path/to/watermark.png');

// Then apply it to any variant
$variant = TinyPeexi::variant($sha)
    ->resize(1200)
    ->watermark(
        assetSha: $watermark->sha,
        position: 'bottomright',
        opacity: 0.5,
        scale: 0.15,
    )
    ->generate();
```

#### Available Watermark Positions

| Position      | Description                         |
|---------------|-------------------------------------|
| `center`      | Center of image                     |
| `topleft`     | Top-left corner                     |
| `topright`    | Top-right corner                    |
| `bottomleft`  | Bottom-left corner                  |
| `bottomright` | Bottom-right corner **(default)**   |
| `tile`        | Tile across entire image            |

---

### Using Presets

Define reusable transformation presets in `config/tinypeexi.php`:

```php
// In config/tinypeexi.php
'defaults' => [
    'thumbnail' => [
        'width' => 200,
        'height' => 200,
        'fit' => 'cover',
        'crop' => 'center',
        'format' => 'webp',
        'quality' => 80,
    ],
]
```

Then use them in your code:

```php
$variant = TinyPeexi::variant($sha)
    ->preset('thumbnail')
    ->generate();
```

You can define as many presets as you need (e.g., `hero_banner`, `avatar`, `og_image`, etc.).

---

### Batch Variant Generation

Generate multiple sizes at once:

```php
$batch = TinyPeexi::variant($asset)->sharpen(1.2)->batchResult(
    sizes: [400, 800, 1200],
    format: 'webp',
);

$batch->enqueued;       // [400, 800, 1200]
$batch->batchId;        // TinyPeexi's id for the batch
$batch->variantNames;   // the names TinyPeexi gave them, or null for a very large batch
$batch->url(800);       // that width's delivery URL
```

The builder's other transforms apply to every width. Each URL uses the name TinyPeexi returned, or, when it left the names out, the plain name with the `batch_id`, which TinyPeexi maps to the real one.

`->batch($sizes, $format)` still works and returns nothing.

---

### Output Formats

| Format | Extension | Notes                          |
|--------|-----------|--------------------------------|
| `jpeg` | `.jpg`    | Best for photos                |
| `png`  | `.png`    | Lossless, supports transparency|
| `webp` | `.webp`   | Modern, smaller files **(default)** |
| `avif` | `.avif`   | Newest, smallest files         |
| `gif`  | `.gif`    | Animated images                |
| `tiff` | `.tiff`   | Print-quality                  |
| `ico`  | `.ico`    | Favicons                       |

`svg` isn't an output format: TinyPeexi refuses it.

---

## ⚙️ Configuration Reference

After publishing, edit `config/tinypeexi.php`:

```php
return [
    // === REQUIRED ===
    'api_url'      => env('TINYPEEXI_API_URL', 'http://localhost:8080'),
    'delivery_url' => env('TINYPEEXI_DELIVERY_URL', env('TINYPEEXI_API_URL', 'http://localhost:8080')),
    'tenant_slug'  => env('TINYPEEXI_TENANT_SLUG', 'dev'),
    'api_key'      => env('TINYPEEXI_API_KEY', ''),

    // === ADVANCED (optional) ===
    'advanced' => [
        'timeout'     => env('TINYPEEXI_TIMEOUT', 10),      // seconds
        'retries'     => env('TINYPEEXI_RETRIES', 3),
        'retry_delay' => env('TINYPEEXI_RETRY_DELAY', 500), // ms

        'upload' => [
            'max_filesize_bytes' => env('TINYPEEXI_MAX_UPLOAD_SIZE', 26214400), // 25MB
            'allowed_mimes'      => ['image/jpeg', 'image/png', 'image/webp', 'image/avif', 'image/gif'],
            'strip_metadata'     => env('TINYPEEXI_STRIP_METADATA', true),
            'auto_optimize'      => env('TINYPEEXI_AUTO_OPTIMIZE', false),
        ],
    ],

    // === PRESETS (optional) ===
    'defaults' => [
        'ecommerce' => [
            'canvas' => 1024, 'pad' => 40, 'background' => 'white',
            'format' => 'jpeg', 'quality' => 85,
        ],
        'thumbnail' => [
            'width' => 200, 'height' => 200, 'fit' => 'cover',
            'crop' => 'center', 'format' => 'webp', 'quality' => 80,
        ],
    ],
];
```

### Environment Variables

| Variable                    | Default              | Description                  |
|-----------------------------|----------------------|------------------------------|
| `TINYPEEXI_API_URL`        | `http://localhost:8080` | Base URL of aipeexi instance |
| `TINYPEEXI_DELIVERY_URL`   | Same as API URL      | CDN/delivery URL             |
| `TINYPEEXI_TENANT_SLUG`    | `dev`                | Your tenant slug             |
| `TINYPEEXI_API_KEY`        | *(empty)*            | Your API key                 |
| `TINYPEEXI_TIMEOUT`        | `10`                 | HTTP timeout (seconds)       |
| `TINYPEEXI_RETRIES`        | `3`                  | Retry count for failed requests |
| `TINYPEEXI_RETRY_DELAY`    | `500`                | Delay between retries (ms)   |
| `TINYPEEXI_MAX_UPLOAD_SIZE`| `26214400`           | Max upload size (bytes)      |
| `TINYPEEXI_STRIP_METADATA` | `true`               | Strip EXIF on upload         |
| `TINYPEEXI_AUTO_OPTIMIZE`  | `false`              | Auto-optimize on upload      |

---

## 🧑‍💻 Real-World Examples

### Profile Avatar Upload

```php
// In a Controller
public function updateAvatar(Request $request)
{
    $request->validate(['avatar' => 'required|image|max:5120']);

    $asset = TinyPeexi::upload($request->file('avatar'));

    // Generate a small square avatar
    $variant = TinyPeexi::variant($asset)
        ->resize(200, 200)
        ->fit('cover')
        ->crop('face')
        ->format('webp')
        ->quality(80)
        ->generate();

    auth()->user()->update(['avatar_url' => $variant->url()]);

    return back()->with('success', 'Avatar updated!');
}
```

### Product Image Upload (E-Commerce)

```php
public function storeProduct(Request $request)
{
    $request->validate(['photo' => 'required|image|max:25600']);

    $asset = TinyPeexi::upload($request->file('photo'));

    // Professional product shot with white background
    $main = TinyPeexi::variant($asset)->ecommerceVariant();

    // Also create a thumbnail
    $thumb = TinyPeexi::variant($asset)
        ->preset('thumbnail')
        ->generate();

    Product::create([
        'name'          => $request->name,
        'image_sha'     => $asset->sha,
        'image_asset_id'=> $asset->id,
        'image_url'     => $main->url(),
        'thumbnail_url' => $thumb->url(),
    ]);

    return redirect()->route('products.index');
}
```

### Responsive Image Set

```php
$asset = TinyPeexi::upload($request->file('hero'));

// Generate multiple sizes for responsive <picture> element
TinyPeexi::variant($asset)->batch(
    sizes: [400, 800, 1200, 1600],
    format: 'webp',
);

// In your Blade template:
// <picture>
//   <source srcset="/m/acme/{sha}/w400.webp 400w,
//                   /m/acme/{sha}/w800.webp 800w,
//                   /m/acme/{sha}/w1200.webp 1200w,
//                   /m/acme/{sha}/w1600.webp 1600w"
//           type="image/webp">
// </picture>
```

### Blog Post with Watermarked Images

```php
$watermarkAsset = TinyPeexi::upload('/path/to/blog-watermark.png');

$asset = TinyPeexi::upload($request->file('blog_image'));

$variant = TinyPeexi::variant($asset)
    ->resize(1200)
    ->format('jpeg')
    ->quality(85)
    ->watermark(
        assetSha: $watermarkAsset->sha,
        position: 'bottomright',
        opacity: 0.3,
        scale: 0.1,
    )
    ->generate();
```

---

## 🔧 Error Handling

Every failure throws a `TinyPeexiException`. `$e->status()` is the HTTP status (0 when TinyPeexi couldn't be reached), and the message carries TinyPeexi's reason:

```php
use Tekkenking\TinyPeexi\Exceptions\TinyPeexiException;

try {
    $asset = TinyPeexi::upload($request->file('image'));
} catch (TinyPeexiException $e) {
    // e.g. "Upload failed (HTTP 415): unsupported file type: text/x-php"
    Log::error('TinyPeexi upload failed', ['status' => $e->status(), 'message' => $e->getMessage()]);

    return back()->withErrors(['image' => 'Image upload failed. Please try again.']);
}
```

Two kinds say more:

| Exception | When |
|---|---|
| `AmbiguousAssetException` (409) | The file was uploaded more than once and no asset id was given. Pass it. |
| `PartialUploadException` | `uploadMany()` failed after its first request. `$e->uploaded` holds the files stored. |

Retries (`advanced.retries`, 3 by default):

- **Uploads** are retried only when TinyPeexi refused them before storing anything (429, 503). A lost connection isn't retried, since the file may have been stored and sending it again would store it twice.
- **Deletes and variants** are also retried on a lost connection and on 500, 502 and 504.
- **A refusal** (400, 402, 404, 409, 413, 415…) is never retried.

---

## 🧪 Testing

Fake TinyPeexi's answers with Laravel's `Http::fake()`. An upload answers with a list, one item per file:

```php
use Illuminate\Support\Facades\Http;

Http::fake([
    '*/v1/assets' => Http::response([[
        'id' => '11111111-2222-4333-8444-555555555555',
        'tenant' => 'acme',
        'sha256' => str_repeat('a', 64),
        'status' => 'queued',
        'orig_key' => 'acme/originals/1',
    ]]),
    '*/v1/variants*' => Http::response(['ok' => true], 200, ['X-Variant-Name' => 'w400.webp']),
]);
```

Or mock the facade:

```php
use Tekkenking\TinyPeexi\DTOs\AssetDto;

TinyPeexi::shouldReceive('upload')->once()->andReturn(new AssetDto('fake_sha', 'fake-asset-id', 'acme', 'queued'));
```

---

## 📋 Method Cheat Sheet

| Method                     | Description                              |
|----------------------------|------------------------------------------|
| `TinyPeexi::upload($file)` | Upload a file, returns `AssetDto` (`sha`, `id`, `tenant`, `status`, `origKey`) |
| `TinyPeexi::uploadMany(array $files)` | Upload several, 10 per request, returns `AssetDto[]` |
| `TinyPeexi::delete($asset)` / `delete($sha, $assetId)` | Delete one upload, returns `true` |
| `TinyPeexi::variant($asset)` / `variant($sha, $assetId)` | Start building a variant |
| `TinyPeexi::originalUrl($asset)` | The original's URL |
| `TinyPeexi::thumbnailUrl($asset, null, $w = 120, $fmt = 'webp')` | A thumbnail's URL |
| `->forAsset($assetOrId)`   | Make the variant from this upload         |
| `->resize($w, $h?)`        | Set target dimensions                    |
| `->fit($mode)`             | Set fit mode                              |
| `->dpr($ratio)`            | Set device pixel ratio                    |
| `->format($fmt)`           | Set output format                         |
| `->quality($q)`            | Set compression quality                   |
| `->progressive()`          | Enable progressive JPEG                   |
| `->stripMetadata()`        | Strip EXIF metadata                       |
| `->crop($position)`         | Set crop anchor                           |
| `->cropRect($x,$y,$w,$h)` | Manual crop rectangle                     |
| `->trim($threshold?)`      | Auto-trim whitespace                      |
| `->rotate($degrees)`       | Rotate image                              |
| `->flip($direction)`       | Flip image                                |
| `->autoOrient()`           | Auto-fix EXIF orientation                 |
| `->blur($sigma)`           | Apply Gaussian blur                       |
| `->sharpen($amount)`       | Apply sharpening                          |
| `->brightness($value)`     | Adjust brightness                         |
| `->contrast($value)`       | Adjust contrast                           |
| `->saturation($value)`     | Adjust saturation                         |
| `->grayscale()`            | Convert to grayscale                      |
| `->canvas($size)`          | Set square canvas size                    |
| `->pad($px)`               | Set canvas padding                        |
| `->background($color)`     | Set background color                      |
| `->removeBg()`             | AI background removal                    |
| `->ecommerce()`            | Flag as e-commerce operation              |
| `->ecommerceVariant(...)`  | Shorthand for e-commerce variant          |
| `->watermark(...)`         | Add image watermark                       |
| `->preset($name)`          | Apply a config preset                     |
| `->batch($sizes, $fmt?)`  | Generate multiple sizes (returns nothing) |
| `->batchResult($sizes, $fmt?)` | Same, returns `VariantBatchDto` with each width's URL |
| `->generate()`             | Execute and return `VariantDto` (`name`, `url()`, `assetId`, `variantId`) |
| `->url()`                  | The URL, without a request                |
| `->toArray()`              | Debug: get params as array                |

---

## 📄 License

MIT License. See [LICENSE](LICENSE) for details.

---

## 🤝 Contributing

Pull requests are welcome! Please open an issue first to discuss what you'd like to change.

---

**Built with ❤️ for Laravel developers by [tekkenking](https://github.com/tekkenking).**
