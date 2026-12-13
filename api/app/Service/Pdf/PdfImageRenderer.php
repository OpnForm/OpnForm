<?php

namespace App\Service\Pdf;

use App\Exceptions\PdfNotSupportedException;
use App\Support\MemoryLimit;
use setasign\Fpdi\Fpdi;

class PdfImageRenderer
{
    /**
     * Render binary image content into a PDF zone.
     */
    public function render(
        Fpdi $pdf,
        string $imageContent,
        float $x,
        float $y,
        float $width,
        float $height
    ): void {
        $tempImage = tempnam(sys_get_temp_dir(), 'pdf_img_');
        if ($tempImage === false) {
            return;
        }

        try {
            file_put_contents($tempImage, $imageContent);
            $imageInfo = @getimagesize($tempImage);
            if ($imageInfo === false) {
                return;
            }

            $mimeToExt = [
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/gif' => 'gif',
            ];
            $ext = $mimeToExt[$imageInfo['mime'] ?? ''] ?? null;
            if (!$ext) {
                return;
            }

            // FPDF embeds JPEGs and opaque PNGs compressed. It converts GIFs and
            // expands PNG color types 4 and 6 into separate color and alpha buffers.
            $hasAlpha = $ext === 'png' && in_array(ord($imageContent[25] ?? "\0"), [4, 6], true);
            $decoded = $hasAlpha || $ext === 'gif' ? $imageInfo[0] * $imageInfo[1] * 12 : 0;
            if (!MemoryLimit::allows($decoded + 3 * strlen($imageContent) + 4 * 1024 * 1024)) {
                throw new PdfNotSupportedException('An image is too large to render in this PDF.');
            }

            $typedTemp = $tempImage . '.' . $ext;
            rename($tempImage, $typedTemp);
            $tempImage = $typedTemp;

            $pdf->Image($tempImage, $x, $y, $width, $height);
        } finally {
            @unlink($tempImage);
        }
    }
}
