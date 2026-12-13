<?php

namespace App\Notifications\Forms;

use App\Events\Forms\FormSubmitted;
use App\Models\Forms\FormSubmission;
use App\Models\PdfTemplate;
use App\Open\MentionParser;
use App\Service\Branding\BrandingPolicy;
use App\Service\Billing\Feature;
use App\Service\Forms\FormSubmissionFormatter;
use App\Service\Forms\SubmissionUrlService;
use App\Service\Formulas\ComputedVariableEvaluator;
use App\Service\Integrations\EmailImagePreview;
use App\Service\Integrations\EmailMessageSize;
use App\Service\Pdf\EmailPdf;
use App\Service\Storage\FileUploadPathService;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Part\DataPart;

class FormEmailNotification extends Notification
{
    private const MAX_PDF_ATTACHMENTS = 3;

    public FormSubmitted $event;
    public ?string $emailTransport = null;
    public ?array $emailTracking = null;
    public EmailMessageSize $size;
    private bool $linksOnly = false;
    private ?array $computedValues = null;
    private array $inlineImages = [];
    /** @var \ArrayObject<string, array{contents:string, mime_type:string}|int> */
    private readonly \ArrayObject $previewCache;
    /** @var \ArrayObject<int, EmailPdf> */
    private readonly \ArrayObject $pdfCache;

    /**
     * Create a new notification instance.
     *
     * @return void
     */
    public function __construct(FormSubmitted $event, private $integrationData)
    {
        $this->event = $event;
        $this->size = new EmailMessageSize();
        $this->previewCache = new \ArrayObject();
        $this->pdfCache = new \ArrayObject();
    }

    public function forRecipient(string $eventId, string $recipientId, bool $linksOnly = false): self
    {
        // Share the prepared files, but keep the size and outcome specific to this attempt.
        $notification = clone $this;
        $notification->size = new EmailMessageSize();
        $notification->emailTracking = ['event' => $eventId, 'recipient' => $recipientId];
        $notification->linksOnly = $linksOnly;
        return $notification;
    }

    /**
     * Get computed variable values for this submission
     */
    private function getComputedValues(): array
    {
        if ($this->computedValues === null) {
            $this->computedValues = ComputedVariableEvaluator::evaluateForSubmission(
                $this->event->form,
                $this->event->data
            );
        }
        return $this->computedValues;
    }

    private function getMailer(): string
    {
        $workspace = $this->event->form->workspace;
        $emailSettings = $workspace->settings['email_settings'] ?? [];

        if (
            $workspace->hasFeature(Feature::CUSTOM_SMTP)
            && $emailSettings
            && !empty($emailSettings['host'])
            && !empty($emailSettings['port'])
            && !empty($emailSettings['username'])
            && !empty($emailSettings['password'])
        ) {
            config([
                'mail.mailers.custom_smtp.host' => $emailSettings['host'],
                'mail.mailers.custom_smtp.port' => $emailSettings['port'],
                'mail.mailers.custom_smtp.encryption' => array_key_exists('encryption', $emailSettings) ? $emailSettings['encryption'] : 'tls',
                'mail.mailers.custom_smtp.username' => $emailSettings['username'],
                'mail.mailers.custom_smtp.password' => $emailSettings['password']
            ]);

            // Laravel caches mailer instances (and their transport) in long-lived processes
            // like queue workers (Horizon). If workspace SMTP settings change, we must purge
            // the cached mailer so the next send uses the updated config.
            Mail::purge('custom_smtp');
            return 'custom_smtp';
        }

        return config('mail.default');
    }

    /**
     * Get the notification's delivery channels.
     *
     * @param mixed $notifiable
     * @return array
     */
    public function via($notifiable)
    {
        return ['mail'];
    }

    /**
     * Get the mail representation of the notification.
     *
     * @param mixed $notifiable
     * @return \Illuminate\Notifications\Messages\MailMessage
     */
    public function toMail($notifiable)
    {
        $mail = (new MailMessage())
            ->mailer($mailer = $this->getMailer())
            ->withSymfonyMessage(function ($message) use ($mailer) {
                $this->emailTransport = config("mail.mailers.$mailer.transport", $mailer);
                if ($this->emailTracking) {
                    $message->getHeaders()->addTextHeader('X-Form-Email-Event-ID', $this->emailTracking['event']);
                    $message->getHeaders()->addTextHeader('X-Form-Email-Recipient-ID', $this->emailTracking['recipient']);
                }
            })
            ->replyTo($this->getReplyToEmail($this->event->form->creator->email))
            ->from($this->getFromEmail(), $this->getSenderName())
            ->subject($this->getSubject());

        // Explicitly selected PDF attachments take priority over optional inline images.
        $pdfLinks = $this->attachPdfTemplatesIfRequested($mail);

        return $mail
            ->withSymfonyMessage(function (Email $message) {
                $this->addCustomHeaders($message);
                $this->addInlineImages($message);
                $this->size->check($message, $this->emailTransport);
            })
            ->markdown('mail.form.email-notification', $this->getMailData() + ['pdfLinks' => $pdfLinks]);
    }

    /**
     * Attach PDFs for selected templates when integration has pdf_template_ids.
     */
    private function attachPdfTemplatesIfRequested(MailMessage $mail): array
    {
        $form = $this->event->form;

        $templateIds = $this->integrationData->pdf_template_ids ?? [];
        if (! is_array($templateIds) || count($templateIds) === 0) {
            return [];
        }
        $templateIds = array_values(array_unique(array_slice($templateIds, 0, self::MAX_PDF_ATTACHMENTS)));

        $submissionId = $this->event->data['submission_id'] ?? null;
        if (! $submissionId) {
            return [];
        }

        $submission = FormSubmission::where('form_id', $form->id)->where('id', $submissionId)->first();
        if (! $submission) {
            return [];
        }

        $links = [];

        foreach ($templateIds as $templateId) {
            $template = PdfTemplate::where('form_id', $form->id)->find($templateId);
            if (! $template) {
                continue;
            }
            try {
                $pdf = $this->pdfCache[$template->id] ??= new EmailPdf($form, $submission, $template);
                $content = $this->linksOnly ? null : $this->pdfAttachment($pdf->path);
                if ($content !== null) {
                    $mail->attachData($content, $pdf->name, ['mime' => 'application/pdf']);
                    continue;
                }
                $links[] = [
                    'name' => $pdf->name,
                    'url' => $pdf->downloadUrl(),
                ];
            } catch (\Throwable $e) {
                $this->size->unavailablePdfs++;
                report($e);
            }
        }

        $this->size->linkedPdfs = count($links);
        return $links;
    }

    private function pdfAttachment(string $path): ?string
    {
        $size = Storage::size($path);
        if (!$this->size->fits($size)) {
            return null;
        }

        $content = $this->readAttachment($path, $size);
        return is_string($content) && $this->size->reserve(strlen($content)) ? $content : null;
    }

    private function formatSubmissionData(bool $createLinks = true, bool $forMentionParsing = false): array
    {
        $formatter = (new FormSubmissionFormatter($this->event->form, $this->event->data))
            ->outputStringsOnly()
            ->useSignedUrlForFiles();

        if ($createLinks) {
            $formatter->createLinks();
        }
        if ($forMentionParsing || ($this->integrationData->include_hidden_fields_submission_data ?? false)) {
            $formatter->showHiddenFields();
        }

        return $formatter->getFieldsWithValue();
    }

    private function getFromEmail(): string
    {
        $workspace = $this->event->form->workspace;
        $emailSettings = $workspace->settings['email_settings'] ?? [];

        if (
            $workspace->hasFeature(Feature::CUSTOM_SMTP)
            && $emailSettings
            && !empty($emailSettings['sender_address'])
        ) {
            return $emailSettings['sender_address'];
        }

        if (
            config('app.self_hosted')
            && isset($this->integrationData->sender_email)
            && $this->validateEmail($this->integrationData->sender_email)
        ) {
            return $this->integrationData->sender_email;
        }

        $baseEmail = config('mail.from.address');
        if (!config('app.self_hosted')) {
            // Insert timestamp before the @ to prevent email grouping
            $parts = explode('@', $baseEmail);
            return $parts[0] . '+' . time() . '@' . $parts[1];
        }

        return $baseEmail;
    }

    private function getSenderName(): string
    {
        $parser = new MentionParser(
            $this->integrationData->sender_name ?? config('app.name'),
            $this->formatSubmissionData(false, true),
            $this->getComputedValues()
        );
        return $parser->parseAsText();
    }

    private function getReplyToEmail($default): string
    {
        $replyTo = $this->integrationData->reply_to ?? null;
        if ($replyTo) {
            $parsedReplyTo = $this->parseReplyTo($replyTo);
            if ($parsedReplyTo && $this->validateEmail($parsedReplyTo)) {
                return $parsedReplyTo;
            }
        }
        return $default;
    }

    private function parseReplyTo(string $replyTo): ?string
    {
        $parser = new MentionParser($replyTo, $this->formatSubmissionData(false, true), $this->getComputedValues());
        return $parser->parseAsText();
    }

    private function getSubject(): string
    {
        $defaultSubject = 'New form submission';
        $parser = new MentionParser(
            $this->integrationData->subject ?? $defaultSubject,
            $this->formatSubmissionData(false, true),
            $this->getComputedValues()
        );
        return $parser->parseAsText();
    }

    private function addCustomHeaders(Email $message): void
    {
        $formId = $this->event->form->id;
        $submissionId = $this->event->data['submission_id'] ?? 'unknown';
        $hashedSubmissionId = md5($submissionId);
        $domain = Str::after(config('app.url'), '://');

        // Create a unique Message-ID for each submission (without timestamp)
        $messageId = "<form-{$formId}-submission-{$hashedSubmissionId}@{$domain}>";

        // Add our custom Message-ID as X-Custom-Message-ID
        $message->getHeaders()->addTextHeader('X-Custom-Message-ID', $messageId);

        // Add X-Entity-Ref-ID header for Google+ notifications
        $message->getHeaders()->addTextHeader('X-Entity-Ref-ID', $messageId);

        // Add References header with the same value as Message-ID
        // This ensures emails are only threaded by submission ID, not by form ID
        $message->getHeaders()->addTextHeader('References', $messageId);

        // Add a unique Thread-Index to further prevent grouping
        $threadIndex = base64_encode(pack('H*', md5($formId . $submissionId)));
        $message->getHeaders()->addTextHeader('Thread-Index', $threadIndex);
    }

    private function getMailData(): array
    {
        $form = $this->event->form;
        $hasAdvancedEmailCustomization = $form->workspace?->hasFeature(Feature::EMAIL_ADVANCED) ?? false;
        $fields = $this->prepareInlineImages($this->formatSubmissionData());

        $emailAppearance = $hasAdvancedEmailCustomization ? [
            'logoUrl' => $this->integrationData->logo_url ?? null,
            'fontFamily' => $this->integrationData->font_family ?? null,
            'fontColor' => $this->integrationData->font_color ?? null,
            'outerBackgroundColor' => $this->integrationData->outer_background_color ?? null,
            'innerBackgroundColor' => $this->integrationData->inner_background_color ?? null,
        ] : [];

        return [
            'emailContent' => $this->getEmailContent(),
            'fields' => $fields,
            'form' => $form,
            'integrationData' => $this->integrationData,
            'noBranding' => app(BrandingPolicy::class)->canRemoveFormBranding($form),
            'submission_id' => $this->getEncodedSubmissionId(),
            'emailAppearance' => $emailAppearance,
        ];
    }

    private function prepareInlineImages(array $fields): array
    {
        $this->inlineImages = [];

        if (
            !($this->integrationData->include_submission_data ?? false)
            || !($this->integrationData->embed_uploaded_images ?? false)
        ) {
            return $fields;
        }

        foreach ($fields as &$field) {
            if (empty($field['email_data']) || !is_array($field['email_data'])) {
                continue;
            }

            foreach ($field['email_data'] as &$file) {
                if (empty($file['is_image'])) {
                    continue;
                }
                $inlineImage = $this->linksOnly ? null : $this->prepareInlineImage($file);
                if ($inlineImage) {
                    $file['inline_cid'] = $inlineImage['cid'];
                } else {
                    $this->size->linkedImages++;
                }
            }
            unset($file);
        }
        unset($field);

        return $fields;
    }

    private function prepareInlineImage(array $file): ?array
    {
        if (empty($file['file_name'])) {
            return null;
        }

        $cid = hash('sha256', $this->event->form->id . '|' . $file['file_name']) . '@opnform';
        if (isset($this->inlineImages[$cid])) {
            return $this->inlineImages[$cid];
        }

        try {
            $cached = $this->previewCache[$cid] ?? null;
            // Zero marks an unusable image. For previews that did not fit, keep
            // only the byte count so another recipient with more room can try.
            if (is_int($cached) && !$this->size->fits($cached)) {
                return null;
            }
            $preview = is_array($cached) ? $cached : $this->loadPreview($file['file_name']);
            if (!$preview) {
                $this->previewCache[$cid] = 0;
                return null;
            }
            $bytes = strlen($preview['contents']);
            if (!$this->size->reserve($bytes)) {
                $this->previewCache[$cid] ??= $bytes;
                return null;
            }

            $this->previewCache[$cid] = $preview;
            $this->inlineImages[$cid] = $preview + [
                'cid' => $cid,
                'file_name' => $file['label'] ?? $file['file_name'],
            ];

            return $this->inlineImages[$cid];
        } catch (\Throwable $exception) {
            report($exception);

            return null;
        }
    }

    private function loadPreview(string $name): ?array
    {
        $path = FileUploadPathService::getFileUploadPath($this->event->form->id, $name);
        if (!Storage::exists($path)) {
            return null;
        }

        $size = Storage::size($path);
        if ($size > EmailImagePreview::MAX_SOURCE_BYTES) {
            return null;
        }

        $contents = $this->readAttachment($path, $size);
        return is_string($contents) ? EmailImagePreview::make($contents) : null;
    }

    private function readAttachment(string $path, int $size): ?string
    {
        // Leave room for the storage adapter's buffers and for rendering the mail.
        if ($size <= 0 || !EmailMessageSize::hasMemory($size * 2 + 8 * 1024 * 1024)) {
            return null;
        }
        $stream = Storage::readStream($path);
        if (!is_resource($stream)) {
            return null;
        }
        try {
            $contents = stream_get_contents($stream, $size + 1);
            return is_string($contents) && strlen($contents) === $size ? $contents : null;
        } finally {
            fclose($stream);
        }
    }

    private function addInlineImages(Email $message): void
    {
        foreach ($this->inlineImages as $image) {
            $message->addPart(
                (new DataPart($image['contents'], $image['file_name'], $image['mime_type']))
                    ->asInline()
                    ->setContentId($image['cid'])
            );
        }
    }

    private function getEmailContent(): string
    {
        $parser = new MentionParser(
            $this->integrationData->email_content ?? '',
            $this->formatSubmissionData(true, true),
            $this->getComputedValues()
        );
        $html = $parser->parse();

        return $this->convertResizeAlignmentToInlineStyles($html);
    }

    /**
     * Convert quill-resize-module CSS classes to inline styles for email client compatibility.
     * Email clients often strip class-based styles; inline styles are required.
     */
    private function convertResizeAlignmentToInlineStyles(string $html): string
    {
        $alignments = [
            'ql-resize-style-left' => 'float:left; margin:0 1em 1em 0;',
            'ql-resize-style-right' => 'float:right; margin:0 0 1em 1em;',
            'ql-resize-style-center' => 'display:block; margin:auto; text-align:center;',
            'ql-resize-style-full' => 'width:100% !important;',
        ];

        // Match tags once, consuming large quoted attributes without backtracking.
        return preg_replace_callback(
            '/<([a-z]+)\b((?:[^>"\']++|"[^"]*+"|\'[^\']*+\')*+)>/i',
            function ($match) use ($alignments) {
                $attributes = $match[2];
                preg_match_all(
                    '/\s+([a-z_:][a-z0-9_.:-]*)\s*=\s*(?:"([^"]*+)"|\'([^\']*+)\'|([^\s>]+))/i',
                    $attributes,
                    $attributeMatches,
                    PREG_SET_ORDER | PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL
                );
                $parsedAttributes = [];
                foreach ($attributeMatches as $attribute) {
                    $parsedAttributes[strtolower($attribute[1][0])] ??= [
                        'value' => $attribute[2][0] ?? $attribute[3][0] ?? $attribute[4][0],
                        'offset' => $attribute[0][1],
                        'length' => strlen($attribute[0][0]),
                    ];
                }
                $classAttribute = $parsedAttributes['class'] ?? null;
                if (!$classAttribute) {
                    return $match[0];
                }

                $classes = preg_split('/\s+/', trim($classAttribute['value']));
                $style = '';
                foreach ($alignments as $class => $inlineStyle) {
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

                usort($replacements, fn ($left, $right) => $right['offset'] <=> $left['offset']);
                foreach ($replacements as $replacement) {
                    $attributes = substr_replace($attributes, $replacement['value'], $replacement['offset'], $replacement['length']);
                }

                return '<' . $match[1] . $attributes . ' style="' . e($style, false) . '">';
            },
            $html
        ) ?? $html;
    }

    private function getEncodedSubmissionId(): ?string
    {
        $submissionId = $this->event->data['submission_id'] ?? null;
        if (!$submissionId) {
            return null;
        }

        return SubmissionUrlService::getSubmissionIdentifierById($this->event->form, $submissionId);
    }

    public static function validateEmail($email): bool
    {
        return (bool)filter_var($email, FILTER_VALIDATE_EMAIL);
    }
}
