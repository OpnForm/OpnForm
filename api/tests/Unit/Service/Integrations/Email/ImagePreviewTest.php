<?php

use App\Service\Integrations\Email\ImagePreview;

beforeEach(function (): void {
    // Exercise decoding independently of memory used by other tests in this worker.
    $this->originalLimit = ini_set('memory_limit', (string) (memory_get_usage(true) + 64 * 1024 * 1024));
});

afterEach(function (): void {
    ini_set('memory_limit', $this->originalLimit);
});

it('keeps the aspect ratio and transparency of tall PNG previews', function (): void {
    $image = imagecreatetruecolor(400, 1600);
    imagealphablending($image, false);
    imagesavealpha($image, true);
    imagefill($image, 0, 0, imagecolorallocatealpha($image, 20, 100, 200, 80));
    ob_start();
    imagepng($image);
    $bytes = ob_get_clean();
    $preview = ImagePreview::make($bytes);

    $result = imagecreatefromstring($preview->contents);
    expect($preview->mimeType)->toBe('image/png')
        ->and(imagesx($result))->toBe(300)
        ->and(imagesy($result))->toBe(1200)
        ->and(imagecolorsforindex($result, imagecolorat($result, 100, 100))['alpha'])->toBe(80);
});

it('applies the camera orientation when resizing a JPEG', function (): void {
    $image = imagecreatetruecolor(1800, 900);
    ob_start();
    imagejpeg($image);
    $jpeg = ob_get_clean();
    // APP1 with a little-endian IFD0 containing only Orientation = 6 (90 degrees clockwise).
    $exif = "Exif\0\0II" . pack('vVvvvVVV', 42, 8, 1, 0x0112, 3, 1, 6, 0);
    $jpeg = substr($jpeg, 0, 2) . "\xFF\xE1" . pack('n', strlen($exif) + 2) . $exif . substr($jpeg, 2);
    $preview = ImagePreview::make($jpeg);

    [$width, $height] = getimagesizefromstring($preview->contents);
    expect($preview->mimeType)->toBe('image/jpeg')
        ->and([$width, $height])->toBe([600, 1200])
        ->and(strlen($preview->contents))->toBeLessThanOrEqual(300_000);
})->skip(!function_exists('exif_read_data'), 'EXIF is unavailable on this installation.');

it('reduces a detailed PNG below the byte budget even when its dimensions already fit', function (): void {
    $image = imagecreatetruecolor(700, 500);
    for ($y = 0; $y < 500; $y++) {
        for ($x = 0; $x < 700; $x++) {
            imagesetpixel($image, $x, $y, crc32("{$x}-{$y}") & 0xFFFFFF);
        }
    }
    ob_start();
    imagepng($image);
    $bytes = ob_get_clean();
    $preview = ImagePreview::make($bytes);

    expect(strlen($bytes))->toBeGreaterThan(300_000)
        ->and(strlen($preview->contents))->toBeLessThanOrEqual(300_000)
        ->and(getimagesizefromstring($preview->contents)[0])->toBeLessThan(700);
});

it('keeps small GIFs intact and skips large animations, unsupported files and unsafe dimensions', function (): void {
    $gif = base64_decode('R0lGODlhAQABAIAAAAAAAP///ywAAAAAAQABAAACAUwAOw==');
    $preview = ImagePreview::make($gif);
    expect($preview->contents)->toBe($gif)
        ->and($preview->mimeType)->toBe('image/gif')
        ->and(ImagePreview::make(str_pad($gif, 300_001, "\0")))->toBeNull()
        ->and(ImagePreview::make('<svg/>'))->toBeNull()
        ->and(ImagePreview::make(''))->toBeNull()
        ->and(ImagePreview::make(substr_replace($gif, pack('vv', 8000, 8000), 6, 4)))->toBeNull();
});
