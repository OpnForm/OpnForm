<?php

use App\Service\Integrations\Email\QuillImageAlignment;

it('inlines only Quill alignment and preserves the other image attributes', function (string $attributes): void {
    $html = '<img '.$attributes.' alt="1 > 0" src="https://example.com/image.jpg?a=1&amp;b=2">';
    $result = QuillImageAlignment::inline($html);

    expect($result)->toContain('class="other"', 'alt="1 > 0"', 'src="https://example.com/image.jpg?a=1&amp;b=2"')
        ->toContain('style="display:block; margin:auto; text-align:center;max-width:40px"')
        ->not->toContain('ql-resize-style-center')
        ->and(QuillImageAlignment::inline($result))->toBe($result);
})->with([
    'class first' => ['class="other ql-resize-style-center" style="max-width:40px"'],
    'style first' => ["style='max-width:40px' class='ql-resize-style-center other'"],
]);
