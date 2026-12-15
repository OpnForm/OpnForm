<?php

namespace App\Http\Controllers\Forms;

use App\Http\Requests\Templates\FormTemplateRequest;
use App\Http\Resources\FormTemplateResource;
use App\Models\Template;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

class TemplateController extends Controller
{
    private function getProdTemplates(string|false $slug = false): ?array
    {
        if (!config('app.self_hosted') || !config('opnform.show_official_templates')) {
            return [];
        }

        $prodTemplates = Cache::remember('prod_templates', 3600, function (): ?array {
            $response = Http::get('https://api.opnform.com/templates');
            if ($response->successful()) {
                return collect($response->json())->map(function ($item): array {
                    $item['from_prod'] = true;
                    return $item;
                })->toArray();
            }

            return null;
        });
        if ($slug) {
            return collect($prodTemplates)->filter(function ($item) use ($slug): bool {
                return $item['slug'] === $slug;
            })->toArray();
        }
        return $prodTemplates;
    }

    public function index(Request $request): JsonResponse
    {
        $limit = (int) $request->input('limit', 0);
        $onlyMy = (bool) $request->input('onlymy', false);

        $query = Template::query();

        if (Auth::check()) {
            if ($onlyMy) {
                $query->where('creator_id', Auth::id());
            } else {
                $query->where(function ($q): void {
                    $q->where('publicly_listed', true)
                        ->orWhere('creator_id', Auth::id());
                });
            }
        } else {
            $query->where('publicly_listed', true);
        }

        if ($limit > 0) {
            $query->limit($limit);
        }

        $templates = $query->orderByDesc('created_at')->get();

        return response()->json(array_merge(
            FormTemplateResource::collection($templates)->toArray($request),
            $this->getProdTemplates()
        ));
    }

    public function create(FormTemplateRequest $request): JsonResponse
    {
        $this->authorize('create', Template::class);

        // Create template
        $template = $request->getTemplate();
        $template->save();

        return $this->success([
            'message' => 'Template was created.',
            'template_id' => $template->id,
            'data' => new FormTemplateResource($template),
        ]);
    }

    public function update(FormTemplateRequest $request, string $id): JsonResponse
    {
        $template = Template::findOrFail($id);
        $this->authorize('update', $template);

        $template->update($request->getUpdateAttributes());

        return $this->success([
            'message' => 'Template was updated.',
            'template_id' => $template->id,
            'data' => new FormTemplateResource($template),
        ]);
    }

    public function destroy($id): JsonResponse
    {
        $template = Template::findOrFail($id);
        $this->authorize('delete', $template);

        $template->delete();

        return $this->success([
            'message' => 'Template was deleted.',
        ]);
    }

    public function show(string $slug): FormTemplateResource|array|null
    {
        $template = Template::whereSlug($slug)->first();
        if ($template) {
            abort_unless($template->publicly_listed || (Auth::check() && $template->creator_id === Auth::id()), 404);
            return new FormTemplateResource($template);
        }

        // Get prod template by slug and return first match (or null if not found)
        $prodTemplates = $this->getProdTemplates($slug);
        // Use array_values to reindex since filter() preserves original keys
        return !empty($prodTemplates) ? array_values($prodTemplates)[0] : null;
    }
}
