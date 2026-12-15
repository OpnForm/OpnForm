<?php

use App\Exceptions\PdfNotSupportedException;
use App\Http\Controllers\Forms\FormController;
use App\Models\Forms\Form;
use App\Models\User;
use App\Models\Workspace;
use App\Service\Pdf\PdfImageResolver;
use App\Service\Pdf\PdfRemoteImageUrl;
use App\Service\Pdf\PdfSafeImageFetcher;
use App\Service\Storage\FileUploadPathService;
use App\Service\Storage\FilenameUrlEncoder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\UnableToCheckFileExistence;
use Tests\TestCase;
use Tests\TestHelpers\MemoryHeadroom;

uses(TestCase::class);

beforeEach(function (): void {
    Storage::fake('local');
    config(['opnform.webhooks.allow_private_urls' => false]);
});

function createPdfImageResolverTestForm(): Form
{
    $user = User::factory()->create();
    $workspace = Workspace::create(['name' => 'PDF Test Workspace', 'icon' => '📝']);
    $user->workspaces()->attach($workspace->id, ['role' => 'admin']);

    return Form::factory()
        ->forWorkspace($workspace)
        ->createdBy($user)
        ->withProperties([
            ['id' => 'name', 'name' => 'Name', 'type' => 'text'],
        ])
        ->create();
}

function pdfResolverTinyPngBytes(): string
{
    return base64_decode(
        'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/w8AAgMBAQEAAP8AAAAASUVORK5CYII=',
        true
    ) ?: '';
}

describe('PdfImageResolver', function (): void {
    it('declines PDF generation before opening an image too large for the worker', function (): void {
        $form = createPdfImageResolverTestForm();
        $path = FileUploadPathService::getFileUploadPath($form->id, 'photo.png');
        Storage::shouldReceive('exists')->with($path)->once()->andReturnTrue();
        Storage::shouldReceive('size')->with($path)->once()->andReturn(16 * 1024 * 1024);
        Storage::shouldNotReceive('readStream', 'get');

        $resolve = fn (): ?string => (new PdfImageResolver($form))->resolveContent('photo.png');
        expect(fn (): ?string => MemoryHeadroom::with(20, $resolve))->toThrow(PdfNotSupportedException::class);
    });

    it('reclaims a previous message before declining a small PDF image', function (): void {
        $form = createPdfImageResolverTestForm();
        Storage::put(FileUploadPathService::getFileUploadPath($form->id, 'photo.png'), pdfResolverTinyPngBytes());
        $resolver = new PdfImageResolver($form);
        $content = MemoryHeadroom::with(20, function () use ($resolver): ?string {
            $previous = new stdClass();
            $previous->view = $previous;
            $previous->body = str_repeat('x', 14 * 1024 * 1024);
            unset($previous);

            return $resolver->resolveContent('photo.png');
        });

        expect($content)->toBe(pdfResolverTinyPngBytes());
    });

    it('does not fetch unsafe remote image urls', function (): void {
        Http::fake();

        $resolver = new PdfImageResolver();
        $content = $resolver->resolveContent('https://169.254.169.254/latest/meta-data/iam/security-credentials/');

        expect($content)->toBeNull();
        Http::assertNothingSent();
    });

    it('fetches safe public remote image urls when not in storage', function (): void {
        Http::fake([
            'https://images.unsplash.com/*' => Http::response(
                pdfResolverTinyPngBytes(),
                200,
                ['Content-Type' => 'image/png']
            ),
        ]);

        $resolver = new PdfImageResolver();
        $content = $resolver->resolveContent(
            'https://images.unsplash.com/photo-1779638715091-90c701d94efd?crop=entropy&cs=tinysrgb&fit=max&fm=jpg&q=80&w=1080'
        );

        expect($content)->toBe(pdfResolverTinyPngBytes());
        Http::assertSentCount(1);
    });

    it('does not treat unsplash photo ids as encoded storage filenames', function (): void {
        Http::fake([
            'https://images.unsplash.com/*' => Http::response(
                pdfResolverTinyPngBytes(),
                200,
                ['Content-Type' => 'image/png']
            ),
        ]);

        expect(FilenameUrlEncoder::isEncoded('photo-1779638715091-90c701d94efd'))->toBeFalse();

        $resolver = new PdfImageResolver();
        $content = $resolver->resolveContent(
            'https://images.unsplash.com/photo-1779638715091-90c701d94efd?fm=jpg&w=1080'
        );

        expect($content)->toBe(pdfResolverTinyPngBytes());
        Http::assertSentCount(1);
    });

    it('prefers storage over remote fetch for local asset urls', function (): void {
        Http::fake();
        Storage::put('assets/forms/photo.png', 'stored-image-bytes');

        $resolver = new PdfImageResolver();
        $content = $resolver->resolveContent(route('forms.assets.show', ['photo.png']));

        expect($content)->toBe('stored-image-bytes');
        Http::assertNothingSent();
    });

    it('prefers form assets over submission storage for local asset urls', function (): void {
        Http::fake();
        $form = createPdfImageResolverTestForm();
        $fileName = 'photo.png';
        Storage::put(FileUploadPathService::getFileUploadPath($form->id, $fileName), 'submission-bytes');
        Storage::put(FormController::ASSETS_UPLOAD_PATH . '/' . $fileName, 'asset-bytes');

        $resolver = new PdfImageResolver($form);
        $content = $resolver->resolveContent(route('forms.assets.show', [$fileName]));

        expect($content)->toBe('asset-bytes');
        Http::assertNothingSent();
    });

    it('resolves asset path urls from storage when host matches front url', function (): void {
        Http::fake();
        config(['app.url' => 'http://api.test']);
        config(['app.front_url' => 'http://frontend.test']);
        Storage::put(FormController::ASSETS_UPLOAD_PATH . '/photo.png', 'asset-bytes');

        $resolver = new PdfImageResolver();
        $content = $resolver->resolveContent('http://frontend.test/forms/assets/photo.png');

        expect($content)->toBe('asset-bytes');
        Http::assertNothingSent();
    });

    it('treats localhost and 127.0.0.1 as the same app origin', function (): void {
        Http::fake();
        config(['app.url' => 'http://localhost']);
        Storage::put(FormController::ASSETS_UPLOAD_PATH . '/photo.png', 'asset-bytes');

        $resolver = new PdfImageResolver();
        $content = $resolver->resolveContent('http://127.0.0.1/forms/assets/photo.png');

        expect($content)->toBe('asset-bytes');
        Http::assertNothingSent();
    });

    it('does not remote-fetch app-origin urls regardless of scheme', function (): void {
        Http::fake();
        config(['app.url' => 'http://api.test']);
        Storage::put(FormController::ASSETS_UPLOAD_PATH . '/photo.png', 'asset-bytes');

        $resolver = new PdfImageResolver();
        $content = $resolver->resolveContent('https://api.test/forms/assets/photo.png');

        expect($content)->toBe('asset-bytes');
        Http::assertNothingSent();
    });

    it('caches repeated image lookups within the same resolver instance', function (): void {
        Http::fake([
            'https://images.unsplash.com/*' => Http::response(
                pdfResolverTinyPngBytes(),
                200,
                ['Content-Type' => 'image/png']
            ),
        ]);

        $resolver = new PdfImageResolver();
        $url = 'https://images.unsplash.com/photo-12345?auto=format&fit=crop&w=900';

        expect($resolver->resolveContent($url))->toBe(pdfResolverTinyPngBytes());
        expect($resolver->resolveContent($url))->toBe(pdfResolverTinyPngBytes());
        Http::assertSentCount(1);
    });

    it('does not remote-fetch app-origin urls that miss storage', function (): void {
        Http::fake();

        $resolver = new PdfImageResolver();
        $content = $resolver->resolveContent(route('forms.assets.show', ['missing.png']));

        expect($content)->toBeNull();
        Http::assertNothingSent();
    });

    it('does not treat remote urls with asset-like paths as local', function (): void {
        Http::fake([
            'https://images.unsplash.com/*' => Http::response(
                pdfResolverTinyPngBytes(),
                200,
                ['Content-Type' => 'image/png']
            ),
        ]);
        Storage::put(FormController::ASSETS_UPLOAD_PATH . '/photo.png', 'colliding-local-asset');

        $resolver = new PdfImageResolver();
        $content = $resolver->resolveContent('https://images.unsplash.com/forms/assets/photo.png');

        expect($content)->toBe(pdfResolverTinyPngBytes());
        Http::assertSentCount(1);
    });

    it('resolves uploaded form asset urls from storage', function (): void {
        Http::fake();
        $fileName = 'logo_550e8400-e29b-41d4-a716-446655440000.png';
        Storage::put(FormController::ASSETS_UPLOAD_PATH . '/' . $fileName, 'asset-bytes');

        $resolver = new PdfImageResolver();
        $content = $resolver->resolveContent(route('forms.assets.show', [$fileName]));

        expect($content)->toBe('asset-bytes');
        Http::assertNothingSent();
    });

    it('resolves image content from form submission storage', function (): void {
        $form = createPdfImageResolverTestForm();
        $fileName = 'avatar-test.png';
        Storage::put(FileUploadPathService::getFileUploadPath($form->id, $fileName), 'form-upload-bytes');

        $resolver = new PdfImageResolver($form);
        $content = $resolver->resolveContent($fileName);

        expect($content)->toBe('form-upload-bytes');
    });

    it('resolves encoded submission filenames from storage', function (): void {
        $form = createPdfImageResolverTestForm();
        $fileName = 'my (file)_550e8400-e29b-41d4-a716-446655440000.png';
        Storage::put(FileUploadPathService::getFileUploadPath($form->id, $fileName), 'encoded-upload-bytes');

        $resolver = new PdfImageResolver($form);
        $content = $resolver->resolveContent(FilenameUrlEncoder::encode($fileName));

        expect($content)->toBe('encoded-upload-bytes');
    });

    it('can still resolve the decoded image when the first lookup fails', function (): void {
        $name = 'legacy.png';
        $encoded = FilenameUrlEncoder::encode($name);
        $alias = FormController::ASSETS_UPLOAD_PATH.'/'.$encoded;
        $path = FormController::ASSETS_UPLOAD_PATH.'/'.$name;
        $bytes = pdfResolverTinyPngBytes();
        Storage::put($path, $bytes);
        $stream = Storage::readStream($path);
        Storage::shouldReceive('exists')->with($alias)->once()->andThrow(UnableToCheckFileExistence::forLocation($alias));
        Storage::shouldReceive('exists')->with($path)->once()->andReturnTrue();
        Storage::shouldReceive('size')->with($path)->once()->andReturn(strlen($bytes));
        Storage::shouldReceive('readStream')->with($path)->once()->andReturn($stream);

        expect((new PdfImageResolver())->resolveContent($encoded))->toBe($bytes);
    });

    it('resolves encoded submission filenames containing exclamation marks', function (): void {
        $form = createPdfImageResolverTestForm();
        $fileName = 'Important!-document_550e8400-e29b-41d4-a716-446655440000.png';
        Storage::put(FileUploadPathService::getFileUploadPath($form->id, $fileName), 'important-upload-bytes');

        $resolver = new PdfImageResolver($form);
        $content = $resolver->resolveContent(FilenameUrlEncoder::encode($fileName));

        expect($content)->toBe('important-upload-bytes');
    });

    it('resolves encoded submission filenames containing asterisks', function (): void {
        $form = createPdfImageResolverTestForm();
        $fileName = 'star*file_550e8400-e29b-41d4-a716-446655440000.png';
        Storage::put(FileUploadPathService::getFileUploadPath($form->id, $fileName), 'star-upload-bytes');

        $resolver = new PdfImageResolver($form);
        $content = $resolver->resolveContent(FilenameUrlEncoder::encode($fileName));

        expect($content)->toBe('star-upload-bytes');
    });

    it('does not probe arbitrary storage keys for slash-containing values', function (): void {
        Storage::put('private/nested/photo.png', 'private-bytes');

        $resolver = new PdfImageResolver();
        $content = $resolver->resolveContent('private/nested/photo.png');

        expect($content)->toBeNull();
    });
});

describe('PdfSafeImageFetcher', function (): void {
    it('pins the validated public destination ip for remote image requests', function (): void {
        $options = PdfRemoteImageUrl::requestOptions('https://93.184.216.34/image.png');

        expect($options['allow_redirects'])->toBeFalse()
            ->and($options['curl'][CURLOPT_RESOLVE])->toBe(['93.184.216.34:443:93.184.216.34']);
    });

    it('rejects non-image content types', function (): void {
        Http::fake([
            'https://images.unsplash.com/*' => Http::response(
                '<html></html>',
                200,
                ['Content-Type' => 'text/html']
            ),
        ]);

        $fetcher = new PdfSafeImageFetcher();
        $content = $fetcher->fetch('https://images.unsplash.com/photo-12345');

        expect($content)->toBeNull();
    });

    it('rejects private urls even when private webhook urls are allowed', function (): void {
        config(['opnform.webhooks.allow_private_urls' => true]);
        Http::fake();

        $fetcher = new PdfSafeImageFetcher();
        $content = $fetcher->fetch('https://127.0.0.1/internal.png');

        expect($content)->toBeNull();
        Http::assertNothingSent();
    });

    it('rejects Teredo image urls before making a request', function (bool $allowPrivateWebhooks): void {
        config(['opnform.webhooks.allow_private_urls' => $allowPrivateWebhooks]);
        Http::fake();

        $fetcher = new PdfSafeImageFetcher();
        $content = $fetcher->fetch('https://[2001:0:4136:e378:8000:63bf:3f57:fefe]/image.png');

        expect($content)->toBeNull();
        Http::assertNothingSent();
    })->with([false, true]);

    it('rejects responses whose content-length exceeds the download limit', function (): void {
        Http::fake([
            'https://images.unsplash.com/*' => Http::response(
                'ignored',
                200,
                [
                    'Content-Type' => 'image/png',
                    'Content-Length' => (string) (6 * 1024 * 1024),
                ]
            ),
        ]);

        $fetcher = new PdfSafeImageFetcher();
        $content = $fetcher->fetch('https://images.unsplash.com/photo-12345');

        expect($content)->toBeNull();
    });

    it('rejects response bodies that exceed the download limit', function (): void {
        Http::fake([
            'https://images.unsplash.com/*' => Http::response(
                str_repeat('a', (5 * 1024 * 1024) + 1),
                200,
                ['Content-Type' => 'image/png']
            ),
        ]);

        $fetcher = new PdfSafeImageFetcher();
        $content = $fetcher->fetch('https://images.unsplash.com/photo-12345');

        expect($content)->toBeNull();
    });

    it('rejects chunked response bodies that exceed the download limit', function (): void {
        Http::fake([
            'https://images.unsplash.com/*' => Http::response(
                str_repeat('a', (5 * 1024 * 1024) + 1),
                200,
                [
                    'Content-Type' => 'image/png',
                    'Transfer-Encoding' => 'chunked',
                ]
            ),
        ]);

        $fetcher = new PdfSafeImageFetcher();
        $content = $fetcher->fetch('https://images.unsplash.com/photo-12345');

        expect($content)->toBeNull();
    });
});
