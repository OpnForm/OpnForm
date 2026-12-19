<?php

namespace App\Open;

use DOMDocument;
use DOMXPath;
use DOMElement;
use DOMNode;

class MentionParser
{
    private readonly mixed $content;
    private readonly mixed $data;
    private array $computedValues = [];
    private bool $urlFriendly = false;

    public function __construct($content, $data, array $computedValues = [])
    {
        $this->content = $content;
        $this->data = $data;
        $this->computedValues = $computedValues;
    }

    /**
     * Set computed variable values
     */
    public function setComputedValues(array $computedValues): self
    {
        $this->computedValues = $computedValues;
        return $this;
    }

    public function urlFriendlyOutput(bool $enable = true): self
    {
        $this->urlFriendly = $enable;
        return $this;
    }

    public function parse(): string
    {
        return $this->render();
    }

    private function render(?callable $replaceMention = null, bool $decodeEntities = true): string
    {
        $doc = new DOMDocument();
        // Disable libxml errors and use internal errors
        $internalErrors = libxml_use_internal_errors(true);

        // Wrap the content in a root element to ensure it's valid XML
        $wrappedContent = '<root>' . $this->content . '</root>';

        // Load HTML, using UTF-8 encoding
        $doc->loadHTML(mb_convert_encoding($wrappedContent, 'HTML-ENTITIES', 'UTF-8'), LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);

        // Restore libxml error handling
        libxml_use_internal_errors($internalErrors);

        $xpath = new DOMXPath($doc);

        $mentionElements = $xpath->query("//span[@mention or @mention='true']");

        foreach ($mentionElements as $element) {
            if ($element instanceof DOMElement) {
                $fieldId = $element->getAttribute('mention-field-id');
                $fallback = $element->getAttribute('mention-fallback');
                $value = $this->getData($fieldId);

                $replacement = is_array($value) ? implode($this->urlFriendly ? ',+' : ', ', $value) : $value;
                $replacement ??= $fallback !== '' ? $fallback : null;

                if ($replacement !== null) {
                    $textNode = $doc->createTextNode($replaceMention ? $replaceMention($replacement) : $replacement);
                    $element->parentNode->replaceChild($textNode, $element);
                } else {
                    $element->parentNode->removeChild($element);
                }
            }
        }

        // Extract and return the processed HTML content
        $result = $doc->saveHTML($doc->getElementsByTagName('root')->item(0));

        // Remove the root tags we added
        $result = preg_replace('/<\/?root>/', '', $result);

        return trim($decodeEntities
            ? html_entity_decode($result, ENT_QUOTES | ENT_HTML5, 'UTF-8')
            : $result);
    }

    public function parseAsText(): string
    {
        if ($this->urlFriendly) {
            $content = trim($this->content);
            if (preg_match('~^https?://[^<>]*$~iD', $content)) {
                // Plain URLs and editor text share this field. Preserve URL text
                // while handling editor escapes and legacy encoded whitespace.
                $decoded = preg_replace_callback(
                    '~&(?:[a-z][a-z0-9]*;|(?:#[0-9]+|#x[0-9a-f]+);?)~i',
                    static function (array $entity): string {
                        $reference = $entity[0];
                        $doctype = str_starts_with($reference, '&#') ? ENT_XML1 : ENT_HTML5;
                        $decoded = html_entity_decode(rtrim($reference, ';') . ';', ENT_QUOTES | $doctype, 'UTF-8');

                        return in_array($decoded, ['&', '<', '>', '"', "'", ' ', "\t", "\n", "\r", "\u{00A0}"], true)
                            ? $decoded
                            : $reference;
                    },
                    $content,
                );

                return implode("\n", $this->splitTextLines($decoded));
            }
        }

        // The text conversion parses HTML and decodes entities itself.
        return implode("\n", $this->textLines($this->render(decodeEntities: !$this->urlFriendly)));
    }

    public function parseRecipientEntries(): array
    {
        return array_column($this->parseRecipientEntriesWithSource(), 0);
    }

    /**
     * The recipient entries, each with whether a mention gave it: an address taken from the answers
     * rather than written in the template.
     *
     * @return array<int, array{0: string, 1: bool}>
     */
    public function parseRecipientEntriesWithSource(): array
    {
        $prefix = bin2hex(random_bytes(16));
        $replacements = [];
        $html = $this->render(function ($value) use ($prefix, &$replacements): string {
            $placeholder = $prefix . '_' . count($replacements) . '_';
            $replacements[$placeholder] = $value;

            return $placeholder;
        });

        // Only the saved template can create entries. Resolved mentions remain literal text.
        return array_map(
            fn ($entry): array => [strtr($entry, $replacements), str_contains($entry, $prefix)],
            $this->textLines($html, "/\r\n|\n|\r/")
        );
    }

    private function textLines(string $html, string $lineSeparator = "/\n/"): array
    {
        $doc = new DOMDocument();
        $internalErrors = libxml_use_internal_errors(true);

        // Wrap in root element
        $wrappedContent = '<root>' . $html . '</root>';

        $doc->loadHTML(mb_convert_encoding($wrappedContent, 'HTML-ENTITIES', 'UTF-8'), LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_use_internal_errors($internalErrors);

        // Convert HTML to plain text with proper line breaks
        $text = '';
        $this->domToText($doc->getElementsByTagName('root')->item(0), $text);

        return $this->splitTextLines($text, $lineSeparator);
    }

    private function splitTextLines(string $text, string $lineSeparator = "/\n/"): array
    {
        // Clean up the text:
        // 1. Remove escaped newlines
        // 2. Replace multiple newlines with single newline
        // 3. Trim whitespace
        $text = str_replace(['\\n', '\n'], "\n", $text);
        $text = preg_replace('/\n+/', "\n", trim($text));

        $lines = preg_split($lineSeparator, $text);
        $lines = array_map(trim(...), $lines);

        return array_values(array_filter($lines));
    }

    private function domToText(DOMNode $node, string &$text): void
    {
        if ($node->nodeType === XML_TEXT_NODE) {
            $text .= $node->nodeValue;
            return;
        }

        $block_elements = ['div', 'p', 'br', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'ul', 'ol', 'li'];
        $nodeName = strtolower($node->nodeName);

        // Add newline before block elements
        if (in_array($nodeName, $block_elements)) {
            $text .= "\n";
        }

        if ($node->hasChildNodes()) {
            foreach ($node->childNodes as $child) {
                $this->domToText($child, $text);
            }
        }

        // Add newline after block elements
        if (in_array($nodeName, $block_elements)) {
            $text .= "\n";
        }
    }

    private function getData(string $fieldId): array|string|int|float|null
    {
        // First check regular field data
        $value = collect($this->data)->firstWhere('id', $fieldId)['value'] ?? null;

        // If not found, check computed variables (cv_ prefix)
        if ($value === null && isset($this->computedValues[$fieldId])) {
            $value = $this->computedValues[$fieldId];
        }

        if (is_object($value)) {
            $value = (array) $value;
        }

        // Convert booleans to user-friendly text
        if (is_bool($value)) {
            $value = $value ? 'Yes' : 'No';
        }

        if ($this->urlFriendly && $value !== null) {
            return is_array($value)
                ? array_map(urlencode(...), $value)
                : urlencode($value);
        }

        return $value;
    }
}
