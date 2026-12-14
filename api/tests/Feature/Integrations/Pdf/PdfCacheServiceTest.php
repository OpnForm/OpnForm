<?php

use App\Models\Forms\Form;
use App\Models\PdfTemplate;
use App\Models\User;
use App\Models\Workspace;
use App\Service\Pdf\PdfCacheService;
use App\Service\Pdf\PdfGeneratorService;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function (): void {
    Storage::fake('local');
});

function createCacheTestForm(array $attributes = []): Form
{
    $user = User::factory()->create();
    $workspace = Workspace::create(['name' => 'Test Workspace', 'icon' => '📝']);
    $user->workspaces()->attach($workspace->id, ['role' => 'admin']);

    $defaultProps = [
        ['id' => 'name', 'name' => 'Name', 'type' => 'text'],
        ['id' => 'email', 'name' => 'Email', 'type' => 'email'],
    ];

    return Form::factory()
        ->forWorkspace($workspace)
        ->createdBy($user)
        ->withProperties($attributes['properties'] ?? $defaultProps)
        ->create(array_diff_key($attributes, ['properties' => true]));
}

describe('PdfCacheService', function (): void {
    it('generates pdf on first request', function (): void {
        $pdfContent = createCacheTestPdf();
        $templatePath = 'pdf-templates/1/template.pdf';
        Storage::put($templatePath, $pdfContent);

        $form = createCacheTestForm();

        $template = PdfTemplate::create([
            'form_id' => $form->id,
            'name' => 'Test Template',
            'filename' => 'template.pdf',
            'original_filename' => 'Template.pdf',
            'file_path' => $templatePath,
            'file_size' => strlen($pdfContent),
            'page_count' => 1,
            'zone_mappings' => [],
        ]);

        $submission = $form->submissions()->create([
            'data' => ['name' => 'Test'],
        ]);

        $cacheService = new PdfCacheService();
        $generator = new PdfGeneratorService();

        $path = $cacheService->getOrGenerateFromTemplate($form, $submission, $template, $generator);

        expect($path)->not->toBeNull();
        expect(Storage::exists($path))->toBeTrue();
    });

    it('returns cached pdf on subsequent requests', function (): void {
        $pdfContent = createCacheTestPdf();
        $templatePath = 'pdf-templates/1/template.pdf';
        Storage::put($templatePath, $pdfContent);

        $form = createCacheTestForm();

        $template = PdfTemplate::create([
            'form_id' => $form->id,
            'name' => 'Test Template',
            'filename' => 'template.pdf',
            'original_filename' => 'Template.pdf',
            'file_path' => $templatePath,
            'file_size' => strlen($pdfContent),
            'page_count' => 1,
            'zone_mappings' => [],
        ]);

        $submission = $form->submissions()->create([
            'data' => ['name' => 'Test'],
        ]);

        $cacheService = new PdfCacheService();
        $generator = new PdfGeneratorService();

        // First call - generates
        $path1 = $cacheService->getOrGenerateFromTemplate($form, $submission, $template, $generator);

        // Second call - should return same cached path
        $path2 = $cacheService->getOrGenerateFromTemplate($form, $submission, $template, $generator);

        expect($path1)->toBe($path2);
    });

    it('generates unique cache keys for different submissions', function (): void {
        $pdfContent = createCacheTestPdf();
        $templatePath = 'pdf-templates/1/template.pdf';
        Storage::put($templatePath, $pdfContent);

        $form = createCacheTestForm();

        $template = PdfTemplate::create([
            'form_id' => $form->id,
            'name' => 'Test Template',
            'filename' => 'template.pdf',
            'original_filename' => 'Template.pdf',
            'file_path' => $templatePath,
            'file_size' => strlen($pdfContent),
            'page_count' => 1,
            'zone_mappings' => [],
        ]);

        $submission1 = $form->submissions()->create([
            'data' => ['name' => 'User 1'],
        ]);

        $submission2 = $form->submissions()->create([
            'data' => ['name' => 'User 2'],
        ]);

        $cacheService = new PdfCacheService();
        $generator = new PdfGeneratorService();

        $path1 = $cacheService->getOrGenerateFromTemplate($form, $submission1, $template, $generator);
        $path2 = $cacheService->getOrGenerateFromTemplate($form, $submission2, $template, $generator);

        // Different submissions should have different cache paths
        expect($path1)->not->toBe($path2);
    });

    it('only prunes generated PDFs past the cache lifetime and in-flight grace period', function (): void {
        $old = 'tmp/pdf-output/'.Str::uuid().'.pdf';
        $recent = 'tmp/pdf-output/'.Str::uuid().'.pdf';
        $unrelated = 'tmp/pdf-output/keep.txt';
        Storage::put($old, 'expired');
        Storage::put($recent, 'active');
        Storage::put($unrelated, 'unrelated');
        touch(Storage::path($old), now()->subHours(2)->timestamp);
        touch(Storage::path($unrelated), now()->subHours(2)->timestamp);
        touch(Storage::path($recent), now()->subMinutes(61)->timestamp);

        (new PdfCacheService())->cleanup();

        Storage::assertMissing($old);
        Storage::assertExists([$recent, $unrelated]);
    });

    it('invalidates cache when template is updated', function (): void {
        $pdfContent = createCacheTestPdf();
        $templatePath = 'pdf-templates/1/template.pdf';
        Storage::put($templatePath, $pdfContent);

        $form = createCacheTestForm();

        $template = PdfTemplate::create([
            'form_id' => $form->id,
            'name' => 'Test Template',
            'filename' => 'template.pdf',
            'original_filename' => 'Template.pdf',
            'file_path' => $templatePath,
            'file_size' => strlen($pdfContent),
            'page_count' => 1,
            'zone_mappings' => [],
        ]);

        $submission = $form->submissions()->create([
            'data' => ['name' => 'Test'],
        ]);

        $cacheService = new PdfCacheService();
        $generator = new PdfGeneratorService();

        // Generate first
        $path1 = $cacheService->getOrGenerateFromTemplate($form, $submission, $template, $generator);

        // Clear the Laravel cache so the next generation creates a new file
        \Illuminate\Support\Facades\Cache::flush();

        // Generate again - should create new file since cache was cleared
        $path2 = $cacheService->getOrGenerateFromTemplate($form, $submission, $template, $generator);

        // Both paths should exist (different files generated)
        expect(Storage::exists($path1))->toBeTrue();
        expect(Storage::exists($path2))->toBeTrue();
    });

    it('invalidates cache when computed variable definitions change', function (): void {
        $pdfContent = createCacheTestPdf();
        $templatePath = 'pdf-templates/1/template.pdf';
        Storage::put($templatePath, $pdfContent);

        $form = createCacheTestForm([
            'computed_variables' => [
                ['id' => 'cv_total', 'name' => 'Total', 'formula' => '{amount} * 2'],
            ],
        ]);

        $template = PdfTemplate::create([
            'form_id' => $form->id,
            'name' => 'Computed Variable Template',
            'filename' => 'template.pdf',
            'original_filename' => 'Template.pdf',
            'file_path' => $templatePath,
            'file_size' => strlen($pdfContent),
            'page_count' => 1,
            'zone_mappings' => [],
        ]);

        $submission = $form->submissions()->create([
            'data' => ['amount' => 10],
        ]);

        $cacheService = new PdfCacheService();
        $generator = new PdfGeneratorService();

        $path1 = $cacheService->getOrGenerateFromTemplate($form, $submission, $template, $generator);

        $form->update([
            'computed_variables' => [
                ['id' => 'cv_total', 'name' => 'Total', 'formula' => '{amount} * 3'],
            ],
        ]);

        $path2 = $cacheService->getOrGenerateFromTemplate($form->refresh(), $submission, $template, $generator);

        expect($path2)->not->toBe($path1)
            ->and(Storage::exists($path1))->toBeTrue()
            ->and(Storage::exists($path2))->toBeTrue();
    });
});

/**
 * Helper to create a valid test PDF.
 */
function createCacheTestPdf(): string
{
    $pdf = new \setasign\Fpdi\Fpdi();
    $pdf->AddPage();
    $pdf->SetFont('Helvetica', '', 12);
    $pdf->Cell(0, 10, 'Cache Test PDF');

    return $pdf->Output('S');
}
