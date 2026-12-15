<?php

namespace App\Http\Controllers\Content;

use App\Models\Template;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;

class SitemapController extends Controller
{
    public function index(Request $request): array
    {
        return [
            ...$this->getTemplatesUrls(),
        ];
    }

    private function getTemplatesUrls(): array
    {
        $urls = [];
        Template::where('publicly_listed', true)->chunk(100, function ($templates) use (&$urls): void {
            foreach ($templates as $template) {
                $urls[] = [
                    'loc' => '/templates/' . $template->slug,
                ];
            }
        });

        return $urls;
    }
}
