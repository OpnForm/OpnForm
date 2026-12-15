<?php

namespace App\Service\Pdf;

use App\Models\Forms\Form;
use App\Models\Forms\FormSubmission;
use App\Models\PdfTemplate;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

class PdfCacheService
{
    private const int CACHE_TTL = 3600; // 1 hour

    private const string PAGINATION_VERSION = 'fixed-pages-v1';

    private const int LOCK_TTL = 120; // seconds; must exceed slow PDF generation with remote images

    // Use same temp folder as generator for lifecycle cleanup
    private const string TEMP_FOLDER = 'tmp/pdf-output';

    /**
     * Get cached PDF path or generate a new one using a template.
     * Uses locking to prevent duplicate generation from concurrent requests.
     */
    public function getOrGenerateFromTemplate(
        Form $form,
        FormSubmission $submission,
        PdfTemplate $template,
        PdfGeneratorService $generator
    ): string {
        $cacheKey = $this->getTemplateCacheKey($form, $submission, $template);

        // Check if we have a cached path
        $cachedPath = Cache::get($cacheKey);

        if ($cachedPath && Storage::exists($cachedPath)) {
            return $cachedPath;
        }

        // Use atomic lock to prevent concurrent PDF generation
        $lockKey = $cacheKey . ':lock';

        return Cache::lock($lockKey, self::LOCK_TTL)->block(self::LOCK_TTL, function () use ($cacheKey, $form, $submission, $template, $generator): string {
            // Check cache again after acquiring lock (another request may have generated it)
            $cachedPath = Cache::get($cacheKey);
            if ($cachedPath && Storage::exists($cachedPath)) {
                return $cachedPath;
            }

            // Generate new PDF from template
            $pdfPath = $generator->generateFromTemplate($form, $submission, $template);

            // Cache the path
            Cache::put($cacheKey, $pdfPath, self::CACHE_TTL);

            return $pdfPath;
        });
    }

    /**
     * Generate a unique cache key for template-based PDF.
     * Includes template updated_at and computed variable definitions so all inputs
     * that affect the generated content invalidate the cached PDF. The pagination
     * version also bypasses PDFs generated with automatic page breaks.
     */
    private function getTemplateCacheKey(
        Form $form,
        FormSubmission $submission,
        PdfTemplate $template
    ): string {
        $templateVersion = $template->updated_at->timestamp;
        $computedVariablesVersion = hash('sha256', serialize([
            $form->getAttributes(),
            $submission->getAttributes(),
            $template->getAttributes(),
        ]));

        return sprintf(
            'pdf:%d:%d:%d:%d:%s',
            $form->id,
            $submission->id,
            $template->id,
            $templateVersion,
            $computedVariablesVersion
        ) . ':' . self::PAGINATION_VERSION;
    }

    /**
     * Clean up old cached PDFs.
     */
    public function cleanup(): void
    {
        // This would be run via a scheduled command
        // Delete files older than cache TTL from the consistent temp folder
        $files = Storage::files(self::TEMP_FOLDER);

        foreach ($files as $file) {
            $lastModified = Storage::lastModified($file);
            if (time() - $lastModified > self::CACHE_TTL) {
                Storage::delete($file);
            }
        }
    }
}
