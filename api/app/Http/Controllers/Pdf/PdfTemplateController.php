<?php

namespace App\Http\Controllers\Pdf;

use App\Exceptions\PdfNotSupportedException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Pdf\CreatePdfTemplateRequest;
use App\Http\Requests\Pdf\DuplicatePdfTemplateRequest;
use App\Http\Requests\Pdf\UpdatePdfTemplateRequest;
use App\Models\Forms\Form;
use App\Models\PdfTemplate;
use App\Service\Pdf\DuplicatePdfTemplate;
use App\Service\Pdf\PdfFormFieldRenderer;
use App\Service\Pdf\PdfTemplateRebuildService;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use setasign\Fpdi\Fpdi;
use setasign\Fpdi\PdfParser\CrossReference\CrossReferenceException;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PdfTemplateController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    /**
     * List all PDF templates for a form.
     */
    public function index(Form $form): JsonResponse
    {
        $this->authorize('view', $form);

        return response()->json([
            'data' => $form->pdfTemplates()->get(),
        ]);
    }

    /**
     * Upload a new PDF template.
     */
    public function store(CreatePdfTemplateRequest $request, Form $form): JsonResponse
    {
        $this->authorize('update', $form);

        $uuid = (string) Str::uuid();
        $filename = $uuid . '.pdf';
        $path = "pdf-templates/{$form->id}/{$filename}";
        $file = $request->file('file');

        if ($file) {
            try {
                $pageCount = $this->getPageCount($file->getRealPath());
            } catch (PdfNotSupportedException $e) {
                return response()->json([
                    'message' => $e->getMessage(),
                    'errors' => [
                        'file' => [$e->getMessage()],
                    ],
                ], 422);
            }
            Storage::put($path, file_get_contents($file->getRealPath()));
            $fileSize = $file->getSize();
            $originalFilename = $file->getClientOriginalName();
            $message = 'PDF template uploaded successfully. Let\'s customize as per your needs.';
        } else {
            $result = (new PdfFormFieldRenderer())->generate($form);
            Storage::put($path, $result['pdf_content']);
            $pageCount = $result['page_count'];
            $fileSize = strlen($result['pdf_content']);
            $originalFilename = $filename;
            $message = 'PDF template created. Let\'s customize as per your needs.';
        }

        $templateName = $request->input('name') ?: PdfTemplate::generateDefaultTemplateName($form->id);

        $template = PdfTemplate::create([
            'form_id' => $form->id,
            'name' => $templateName,
            'filename' => $filename,
            'original_filename' => $originalFilename,
            'file_path' => $path,
            'file_size' => $fileSize,
            'page_count' => $pageCount,
            'page_manifest' => isset($result) ? $result['pages'] : PdfTemplate::buildDefaultPageManifest($pageCount),
            'zone_mappings' => isset($result) ? $result['zones'] : [],
            'filename_pattern' => PdfTemplate::DEFAULT_FILENAME_PATTERN,
            'remove_branding' => false,
        ]);

        return response()->json([
            'message' => $message,
            'data' => $template,
        ], 201);
    }

    public function duplicate(DuplicatePdfTemplateRequest $request, Form $form, PdfTemplate $pdfTemplate, DuplicatePdfTemplate $duplicator): JsonResponse
    {
        $this->authorize('update', $form);
        abort_unless($pdfTemplate->form_id === $form->id, 404);

        $target = Form::where('workspace_id', $form->workspace_id)
            ->findOrFail($request->validated('target_form_id'));
        $this->authorize('update', $target);

        return response()->json([
            'message' => 'PDF template duplicated successfully.',
            'data' => $duplicator->duplicate($pdfTemplate, $target, $request->validated()),
        ], 201);
    }

    /**
     * Get a specific PDF template.
     */
    public function show(Form $form, PdfTemplate $pdfTemplate): JsonResponse
    {
        $this->authorize('view', $form);

        // Ensure template belongs to form
        if ($pdfTemplate->form_id !== $form->id) {
            abort(404);
        }

        return response()->json([
            'data' => $pdfTemplate,
        ]);
    }

    /**
     * Update a PDF template (zone mappings, name, filename pattern, branding).
     * If page_manifest is sent, the stored PDF file is rebuilt to match the explicit logical page order/content.
     */
    public function update(UpdatePdfTemplateRequest $request, Form $form, PdfTemplate $pdfTemplate): JsonResponse
    {
        $this->authorize('update', $form);

        if ($pdfTemplate->form_id !== $form->id) {
            abort(404);
        }

        $validated = $request->validated();
        $pageManifest = $validated['page_manifest'] ?? null;

        // Rebuild PDF file from explicit page manifest order/content.
        if (is_array($pageManifest) && !empty($pageManifest)) {
            try {
                $service = app(PdfTemplateRebuildService::class);
                $newContent = $service->rebuildFromManifest(
                    $pdfTemplate->file_path,
                    $pageManifest
                );
                abort_unless(Storage::put($pdfTemplate->file_path, $newContent), 500, 'Failed to store the rebuilt PDF template.');
                $validated['file_size'] = strlen($newContent);
            } catch (PdfNotSupportedException $e) {
                return response()->json([
                    'message' => $e->getMessage(),
                    'errors' => ['file' => [$e->getMessage()]],
                ], 422);
            }

            // Renormalize source_page to match the physical position in the
            // rebuilt file. The rebuild writes one physical page per manifest
            // entry (source and blank alike), so the correct value is the
            // 1-based index of the entry in the manifest.
            foreach ($pageManifest as $index => &$entry) {
                if (($entry['type'] ?? 'source') === 'source') {
                    $entry['source_page'] = $index + 1;
                } else {
                    $entry['source_page'] = null;
                }
            }
            unset($entry);
            $validated['page_manifest'] = $pageManifest;
            $validated['page_count'] = count($pageManifest);
        }
        $pdfTemplate->update($validated);

        return response()->json([
            'message' => 'PDF template updated successfully.',
            'data' => $pdfTemplate->fresh(),
        ]);
    }

    /**
     * Delete a PDF template.
     */
    public function destroy(Form $form, PdfTemplate $pdfTemplate): JsonResponse
    {
        $this->authorize('update', $form);

        // Ensure template belongs to form
        if ($pdfTemplate->form_id !== $form->id) {
            abort(404);
        }

        // Check if template is in use by any integration
        if ($pdfTemplate->isInUse()) {
            return response()->json([
                'message' => 'Template already in use, cannot be deleted.'
            ], 422);
        }

        // Delete file from storage
        if (Storage::exists($pdfTemplate->file_path)) {
            Storage::delete($pdfTemplate->file_path);
        }

        $pdfTemplate->delete();

        return response()->json([
            'message' => 'PDF template deleted successfully.',
        ]);
    }

    /**
     * Download the PDF template file.
     */
    public function download(Form $form, PdfTemplate $pdfTemplate): StreamedResponse
    {
        $this->authorize('view', $form);

        // Ensure template belongs to form
        if ($pdfTemplate->form_id !== $form->id) {
            abort(404);
        }

        if (!Storage::exists($pdfTemplate->file_path)) {
            abort(404, 'PDF template file not found.');
        }

        return Storage::download(
            $pdfTemplate->file_path,
            $pdfTemplate->original_filename,
            ['Content-Type' => 'application/pdf']
        );
    }

    /**
     * Get page count from PDF using FPDI (pure PHP, Vapor-compatible).
     *
     * @throws PdfNotSupportedException
     */
    private function getPageCount(string $filePath): int
    {
        try {
            // Use setasign/fpdi to count pages (pure PHP)
            $pdf = new \setasign\Fpdi\Fpdi();

            return $pdf->setSourceFile($filePath);
        } catch (CrossReferenceException $e) {
            // This exception is thrown for PDFs with unsupported compression (PDF 1.5+)
            throw new PdfNotSupportedException();
        } catch (\Throwable $e) {
            // Fail closed so invalid/unreadable PDFs are rejected at upload time.
            throw new PdfNotSupportedException();
        }
    }
}
