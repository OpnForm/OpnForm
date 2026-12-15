<?php

namespace App\Service\Forms;

use App\Models\Forms\Form;
use App\Service\Storage\FilenameUrlEncoder;
use App\Service\Storage\StorageFileNameParser;
use Carbon\Carbon;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Stevebauman\Purify\Facades\Purify;

class FormSubmissionFormatter
{
    public const int SIGNED_FILE_URL_EXPIRATION_MINUTES = 60 * 24;

    /**
     * If true, creates html <a> links for emails and urls
     *
     * @var bool
     */
    private $createLinks = false;

    /**
     * If true, serialize arrays
     *
     * @var bool
     */
    private $outputStringsOnly = false;

    private $showHiddenFields = false;

    private $setEmptyForNoValue = false;

    private $showRemovedFields = false;

    private $useSignedUrlForFiles = false;

    private ?Carbon $signedFileUrlExpiration = null;

    /**
     * Logic resolver needs an array id => value, so we create it here
     */
    private $idFormData = null;

    public function __construct(private readonly Form $form, private readonly array $formData)
    {
        $this->initIdFormData();
    }

    public function createLinks(): static
    {
        $this->createLinks = true;

        return $this;
    }

    public function showHiddenFields(): static
    {
        $this->showHiddenFields = true;

        return $this;
    }

    public function outputStringsOnly(): static
    {
        $this->outputStringsOnly = true;

        return $this;
    }

    public function setEmptyForNoValue(): static
    {
        $this->setEmptyForNoValue = true;

        return $this;
    }

    public function showRemovedFields(): static
    {
        $this->showRemovedFields = true;

        return $this;
    }

    public function useSignedUrlForFiles(?Carbon $expiresAt = null): static
    {
        $this->useSignedUrlForFiles = true;
        $this->signedFileUrlExpiration = $expiresAt ?? app(ExternalSubmissionFileLinkPolicy::class)
            ->expiresAt($this->form->requireWorkspace());

        return $this;
    }

    public function getMatrixString(array $val): string
    {
        $parts = [];
        foreach ($val as $key => $value) {
            if ($value !== null) {
                $parts[] = "$key: $value";
            }
        }
        return implode(' | ', $parts);
    }

    /**
     * Return a nice "FieldName": "Field Response" array
     * - If createLink enabled, returns html link for emails and links
     * Used for CSV exports
     */
    public function getCleanKeyValue(): array
    {
        $data = $this->formData;

        $fields = collect($this->form->properties);
        $removeFields = collect($this->form->removed_properties)->map(function ($field): array {
            return [
                ...$field,
                'removed' => true,
            ];
        });
        if ($this->showRemovedFields) {
            $fields = $fields->merge($removeFields);
        }
        $fields = $fields->filter(function ($field): bool {
            return !Str::of($field['type'])->startsWith('nf-');
        })->values();

        $returnArray = [];
        foreach ($fields as $field) {

            if ($field['removed'] ?? false) {
                $field['name'] = $field['name'] . ' (deleted)';
            }

            // Add ID to avoid name clashes
            $field['name'] = $field['name'] . ' (' . Str::of($field['id']) . ')';

            // If not present skip
            if (!isset($data[$field['id']])) {
                if ($this->setEmptyForNoValue) {
                    $returnArray[$field['name']] = '';
                }

                continue;
            }

            // If hide hidden fields
            if (!$this->showHiddenFields) {
                if (FormLogicPropertyResolver::isHidden($field, $this->idFormData ?? [], $this->form)) {
                    continue;
                }
            }

            if ($this->createLinks && $field['type'] == 'url') {
                $returnArray[$field['name']] = $this->formatUrlLink($data[$field['id']]);
            } elseif ($this->createLinks && $field['type'] == 'email') {
                $returnArray[$field['name']] = $this->formatEmailLink($data[$field['id']]);
            } elseif ($field['type'] == 'multi_select') {
                $val = $data[$field['id']];
                if ($this->outputStringsOnly && is_array($val)) {
                    $returnArray[$field['name']] = $this->implodeCsvSafe($val);
                } else {
                    $returnArray[$field['name']] = $val;
                }
            } elseif ($field['type'] == 'matrix' && is_array($data[$field['id']])) {
                $returnArray[$field['name']] = $this->getMatrixString($data[$field['id']]);
            } elseif (in_array($field['type'], ['files', 'signature'])) {
                if ($this->outputStringsOnly) {
                    $formId = $this->form->id;
                    $returnArray[$field['name']] = implode(
                        ', ',
                        collect($data[$field['id']])->filter(function ($file): bool {
                            return !is_null($file) && !empty($file);
                        })->map(function ($file) use ($formId): string {
                            return $this->getFileUrl($formId, $file);
                        })->toArray()
                    );
                } else {
                    $formId = $this->form->id;
                    $returnArray[$field['name']] = collect($data[$field['id']])->map(function ($file) use ($formId): array {
                        return [
                            'file_url' => $this->getFileUrl($formId, $file),
                            'file_name' => $file,
                        ];
                    });
                }
            } else {
                if (is_array($data[$field['id']]) && $this->outputStringsOnly) {
                    $data[$field['id']] = $this->implodeCsvSafe($data[$field['id']]);
                }
                $returnArray[$field['name']] = $data[$field['id']];
            }
        }

        return $returnArray;
    }

    /**
     * Return a list of fields, with a filled value attribute.
     * Used for humans.
     */
    public function getFieldsWithValue(): array
    {
        $data = $this->formData;
        $fields = $this->form->properties;
        $transformedFields = [];
        foreach ($fields as $field) {
            if (!isset($field['id']) || !isset($data[$field['id']])) {
                continue;
            }

            // If hide hidden fields
            if (!$this->showHiddenFields) {
                if (FormLogicPropertyResolver::isHidden($field, $this->idFormData, $this->form)) {
                    continue;
                }
            }

            if ($this->createLinks && $field['type'] == 'url') {
                $field['value'] = $this->formatUrlLink($data[$field['id']]);
                $field['value_is_html'] = true;
            } elseif ($this->createLinks && $field['type'] == 'email') {
                $field['value'] = $this->formatEmailLink($data[$field['id']]);
                $field['value_is_html'] = true;
            } elseif ($field['type'] == 'checkbox') {
                $field['value'] = $data[$field['id']] ? trans('validation.yes') : trans('validation.no');
            } elseif ($field['type'] == 'date') {
                // As the form shows it: the field's date-fns format, names in the form's language.
                $dateFormat = self::isoFormatFromDateFns($field['date_format'] ?? 'dd/MM/yyyy');
                if (isset($field['with_time']) && $field['with_time']) {
                    $dateFormat .= (isset($field['time_format']) && $field['time_format'] == 24) ? ' HH:mm' : ' h:mma';
                }
                $formatDate = fn ($value): string => (new Carbon($value))->locale($this->form->language ?: 'en')->isoFormat($dateFormat);
                if (is_array($data[$field['id']])) {
                    $field['value'] = isset($data[$field['id']][1]) ? $formatDate($data[$field['id']][0])
                        . ' - ' . $formatDate($data[$field['id']][1]) : $formatDate($data[$field['id']][0]);
                } else {
                    $field['value'] = $formatDate($data[$field['id']]);
                }
            } elseif ($field['type'] == 'multi_select') {
                $val = $data[$field['id']];
                if ($this->outputStringsOnly) {
                    $field['value'] = $this->implodeCsvSafe($val);
                } else {
                    $field['value'] = $val;
                }
            } elseif ($field['type'] == 'matrix') {
                $field['value'] = str_replace(' | ', "\n", $this->getMatrixString($data[$field['id']]));
            } elseif ($field['type'] == 'rich_text') {
                $value = $data[$field['id']];
                if (is_string($value) && $value !== '') {
                    $field['value'] = Purify::clean($value);
                    $field['value_is_html'] = true;
                } else {
                    $field['value'] = $value;
                }
            } elseif (in_array($field['type'], ['files', 'signature'])) {
                if ($this->outputStringsOnly) {
                    $formId = $this->form->id;
                    $emailData = collect($data[$field['id']])->map(function ($file) use ($formId): array {
                        $displayName = $this->getFileDisplayName($file);

                        return [
                            'file_name' => $file,
                            'unsigned_url' => route(
                                'open.forms.submissions.file',
                                [$formId, FilenameUrlEncoder::encode($file)]
                            ),
                            'signed_url' => $this->getFileUrl($formId, $file),
                            'label' => $displayName,
                            'is_image' => $this->isImageFile($displayName),
                        ];
                    })->toArray();

                    if ($this->createLinks) {
                        $field['value'] = implode('<br>', collect($emailData)->map(function ($file): string {
                            $icon = $file['is_image'] ? '🖼️' : '📎';

                            return $this->buildSafeHtmlLink(
                                $file['signed_url'],
                                $icon . ' ' . $file['label']
                            );
                        })->toArray());
                        $field['value_is_html'] = true;
                    } else {
                        $field['value'] = implode(', ', collect($emailData)->pluck('signed_url')->toArray());
                    }
                    $field['email_data'] = $emailData;
                } else {
                    $formId = $this->form->id;
                    $field['value'] = collect($data[$field['id']])->map(function ($file) use ($formId): array {
                        return [
                            'file_url' => $this->getFileUrl($formId, $file),
                            'file_name' => $file,
                        ];
                    });
                }
            } else {
                if (is_array($data[$field['id']]) && $this->outputStringsOnly) {
                    $field['value'] = $this->implodeCsvSafe($data[$field['id']]);
                } else {
                    $field['value'] = $data[$field['id']];
                }
            }

            if ($this->createLinks && empty($field['value_is_html'])) {
                $field['value'] = $this->escapeHtmlValue($field['value']);
                $field['value_is_html'] = true;
            }

            $transformedFields[] = $field;
        }

        return $transformedFields;
    }

    private function formatUrlLink(mixed $value): string
    {
        if (!is_scalar($value)) {
            return $this->escapeHtmlValue($value);
        }

        $label = trim((string) $value);
        $scheme = parse_url($label, PHP_URL_SCHEME);

        if ($scheme !== null && (!is_string($scheme) || !in_array(strtolower($scheme), ['http', 'https'], true))) {
            return $this->escapeHtmlValue($label);
        }

        $url = $scheme === null ? 'https://' . $label : $label;
        $urlParts = parse_url($url);

        if (
            !filter_var($url, FILTER_VALIDATE_URL)
            || !is_array($urlParts)
            || empty($urlParts['host'])
            || isset($urlParts['user'])
            || isset($urlParts['pass'])
        ) {
            return $this->escapeHtmlValue($label);
        }

        return $this->buildSafeHtmlLink($url, $label);
    }

    private function formatEmailLink(mixed $value): string
    {
        $email = is_scalar($value) ? (string) $value : '';

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $this->escapeHtmlValue($value);
        }

        return $this->buildSafeHtmlLink('mailto:' . $email, $email);
    }

    private function buildSafeHtmlLink(string $href, string $label): string
    {
        return '<a href="' . e($href) . '">' . e($label) . '</a>';
    }

    private function getFileDisplayName(string $fileName): string
    {
        $parser = StorageFileNameParser::parse($fileName);

        if ($parser->fileName && $parser->extension) {
            return $parser->fileName . '.' . $parser->extension;
        }

        return $fileName;
    }

    private function isImageFile(string $fileName): bool
    {
        return in_array(strtolower(pathinfo($fileName, PATHINFO_EXTENSION)), [
            'bmp',
            'gif',
            'jpeg',
            'jpg',
            'png',
            'svg',
            'tif',
            'tiff',
            'webp',
        ], true);
    }

    private function escapeHtmlValue(mixed $value): string
    {
        if (is_array($value)) {
            $value = implode(', ', $value);
        } elseif (is_bool($value)) {
            $value = $value ? '1' : '0';
        } elseif ($value === null) {
            $value = '';
        }

        return e((string) $value);
    }

    private function initIdFormData(): void
    {
        $formProperties = collect($this->form->properties);
        foreach ($this->formData as $key => $value) {
            $property = $formProperties->first(function ($item) use ($key): bool {
                return $item['id'] == $key;
            });
            if ($property) {
                $this->idFormData[$property['id']] = $value;
            }
        }
    }

    private function getFileUrl(int|string|null $formId, string $file): string
    {
        // Use base64url encoding to avoid URL encoding issues with special characters
        // See: https://github.com/OpnForm/OpnForm/issues/1024
        $encodedFilename = FilenameUrlEncoder::encode($file);

        return $this->useSignedUrlForFiles ? URL::temporaryPublicSignedRoute(
            'open.forms.submissions.file',
            $this->signedFileUrlExpiration ?? now()->addMinutes(self::SIGNED_FILE_URL_EXPIRATION_MINUTES),
            [$formId, $encodedFilename]
        ) : route('open.forms.submissions.file', [$formId, $encodedFilename]);
    }

    /**
     * Escape a field value for CSV format
     * Wraps fields containing commas or quotes in double quotes
     * Escapes internal quotes by doubling them
     */
    private function escapeCsvField(string|int|float|bool|\Stringable|null $field): string
    {
        // Convert to string if not already
        $field = (string) $field;

        // If field contains comma, double quote, or newline, wrap in quotes
        if (strpos($field, ',') !== false || strpos($field, '"') !== false || strpos($field, "\n") !== false || strpos($field, "\r") !== false) {
            // Escape any existing double quotes by doubling them
            $field = str_replace('"', '""', $field);
            // Wrap the entire field in double quotes
            $field = '"' . $field . '"';
        }

        return $field;
    }

    /**
     * Join array values with commas, properly escaping CSV fields
     */
    private function implodeCsvSafe(array $values): string
    {
        return implode(',', array_map([$this, 'escapeCsvField'], $values));
    }

    /**
     * A date field's format, a date-fns pattern (client/lib/forms/date-format.js), for Carbon's
     * isoFormat: the tokens the field settings make, and words in quotes.
     */
    public static function isoFormatFromDateFns(string $pattern): string
    {
        $tokens = [
            'yyyy' => 'YYYY', 'yy' => 'YY',
            'MMMM' => 'MMMM', 'MMM' => 'MMM', 'MM' => 'MM', 'M' => 'M',
            'dd' => 'DD', 'd' => 'D',
            'EEEE' => 'dddd', 'EEE' => 'ddd',
        ];
        $result = '';
        $length = strlen($pattern);
        $i = 0;
        while ($i < $length) {
            $char = $pattern[$i];
            if ($char === "'") {
                $words = '';
                $i++;
                while ($i < $length) {
                    if ($pattern[$i] === "'" && ($pattern[$i + 1] ?? null) === "'") {
                        $words .= "'";
                        $i += 2;
                        continue;
                    }
                    if ($pattern[$i] === "'") {
                        $i++;
                        break;
                    }
                    $words .= $pattern[$i++];
                }
                $result .= $words === '' ? '' : '[' . str_replace(['[', ']'], ['', ''], $words) . ']';
                continue;
            }
            if (ctype_alpha($char)) {
                $count = 1;
                while (($pattern[$i + $count] ?? null) === $char) {
                    $count++;
                }
                $token = substr($pattern, $i, $count);
                $result .= $tokens[$token] ?? '[' . $token . ']';
                $i += $count;
                continue;
            }
            $result .= $char;
            $i++;
        }
        return $result;
    }
}
