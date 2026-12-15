<?php

namespace App\Service\Integrations\Email;

final class QuillImageAlignment
{
    private const array STYLES = [
        'ql-resize-style-left' => 'float:left; margin:0 1em 1em 0;',
        'ql-resize-style-right' => 'float:right; margin:0 0 1em 1em;',
        'ql-resize-style-center' => 'display:block; margin:auto; text-align:center;',
        'ql-resize-style-full' => 'width:100% !important;',
    ];

    /** Convert Quill alignment classes before email clients strip the stylesheets. */
    public static function inline(string $html): string
    {
        if (!str_contains($html, 'ql-resize-style-')) {
            return $html;
        }

        // Match tags once, consuming large quoted attributes without backtracking.
        return preg_replace_callback(
            '/<([a-z]+)\b((?:[^>"\']++|"[^"]*+"|\'[^\']*+\')*+)>/i',
            self::inlineTag(...),
            $html
        ) ?? $html;
    }

    private static function inlineTag(array $match): string
    {
        $attributes = $match[2];
        $parsedAttributes = self::styleAttributes($attributes);
        $classAttribute = $parsedAttributes['class'] ?? null;
        if (!$classAttribute) {
            return $match[0];
        }

        $classes = preg_split('/\s+/', trim($classAttribute['value']));
        $style = '';
        foreach (self::STYLES as $class => $inlineStyle) {
            if (in_array($class, $classes, true)) {
                $classes = array_values(array_diff($classes, [$class]));
                $style = $inlineStyle . $style;
            }
        }

        if ($style === '') {
            return $match[0];
        }

        $replacements = [[
            'offset' => $classAttribute['offset'],
            'length' => $classAttribute['length'],
            'value' => $classes ? ' class="' . e(implode(' ', $classes), false) . '"' : '',
        ]];
        if ($styleAttribute = $parsedAttributes['style'] ?? null) {
            $style .= $styleAttribute['value'];
            $replacements[] = [...$styleAttribute, 'value' => ''];
        }

        usort($replacements, fn ($left, $right): int => $right['offset'] <=> $left['offset']);
        foreach ($replacements as $replacement) {
            $attributes = substr_replace($attributes, $replacement['value'], $replacement['offset'], $replacement['length']);
        }

        return '<' . $match[1] . $attributes . ' style="' . e($style, false) . '">';
    }

    /** @return array<string, array{value: string, offset: int, length: int}> */
    private static function styleAttributes(string $attributes): array
    {
        // Keep only class and style. All copies of a large src must be released
        // before inlineTag builds a new tag.
        preg_match_all(
            '/\s+([a-z_:][a-z0-9_.:-]*)\s*=\s*(?:"([^"]*+)"|\'([^\']*+)\'|([^\s>]+))/i',
            $attributes,
            $attributeMatches,
            PREG_SET_ORDER | PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL
        );
        $parsedAttributes = [];
        foreach ($attributeMatches as $attribute) {
            $name = strtolower($attribute[1][0]);
            if ($name !== 'class' && $name !== 'style') {
                continue;
            }
            $parsedAttributes[$name] ??= [
                'value' => $attribute[2][0] ?? $attribute[3][0] ?? $attribute[4][0],
                'offset' => $attribute[0][1],
                'length' => strlen($attribute[0][0]),
            ];
        }
        return $parsedAttributes;
    }
}
