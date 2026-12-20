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
use App\Service\Integrations\Email\ImagePreviewCache;
use App\Service\Integrations\Email\InlineImages;
use App\Service\Integrations\Email\MessageSize;
use App\Service\Pdf\PdfCacheService;
use App\Service\Pdf\PdfGeneratorService;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Mime\Email;

class FormEmailNotification extends Notification
{
    private const int MAX_PDF_ATTACHMENTS = 3;
    private const int MAX_TOTAL_ATTACHMENT_BYTES = 15 * 1024 * 1024;

    public FormSubmitted $event;
    public ?string $emailTransport = null;
    public ?array $emailTracking = null;
    private ?array $computedValues = null;
    private ?InlineImages $images = null;
    private ?MailMessage $preparedMail = null;
    private int $pdfAttachmentBytes = 0;

    /**
     * Create a new notification instance.
     *
     * @return void
     */
    public function __construct(FormSubmitted $event, private readonly mixed $integrationData)
    {
        $this->event = $event;
        if (($integrationData->include_submission_data ?? false) && ($integrationData->embed_uploaded_images ?? false)) {
            $this->images = new InlineImages(new ImagePreviewCache($event->form->id));
        }
    }

    public function forRecipient(string $eventId, string $recipientId): self
    {
        $notification = clone $this;
        $notification->emailTracking = ['event' => $eventId, 'recipient' => $recipientId];
        // Share the preview cache, never another recipient's fallback.
        $notification->images = $this->images ? clone $this->images : null;
        return $notification;
    }

    public function withoutPreviews(): ?self
    {
        $mail = $this->images?->fallback();
        if (!$mail) {
            return null;
        }

        $retry = clone $this;
        $retry->images = null;
        $retry->preparedMail = $mail;
        return $retry;
    }

    /**
     * Get computed variable values for this submission
     */
    private function getComputedValues(): array
    {
        $this->computedValues ??= ComputedVariableEvaluator::evaluateForSubmission(
            $this->event->form,
            $this->event->data
        );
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
    public function via($notifiable): array
    {
        return ['mail'];
    }

    /**
     * Get the mail representation of the notification.
     *
     * @param mixed $notifiable
     * @return \Illuminate\Notifications\Messages\MailMessage
     */
    public function toMail($notifiable): MailMessage
    {
        $mailer = $this->getMailer();
        $this->emailTransport = config("mail.mailers.{$mailer}.transport", $mailer);
        if ($this->preparedMail) {
            return $this->preparedMail;
        }

        $event = $this->event;
        $tracking = $this->emailTracking;
        $mail = (new MailMessage())
            ->mailer($mailer)
            ->withSymfonyMessage(static function (Email $message) use ($event, $tracking): void {
                self::addCustomHeaders($message, $event);
                if ($tracking) {
                    $message->getHeaders()->addTextHeader('X-Form-Email-Event-ID', $tracking['event']);
                    $message->getHeaders()->addTextHeader('X-Form-Email-Recipient-ID', $tracking['recipient']);
                }
            })
            ->replyTo($this->getReplyToEmail($this->event->form->creator->email))
            ->from($this->getFromEmail(), $this->getSenderName())
            ->subject($this->getSubject());

        // Explicitly selected PDF attachments take priority over optional inline images.
        $this->attachPdfTemplatesIfRequested($mail);
        if ($this->emailTransport === 'ses' && $this->pdfAttachmentBytes > 0) {
            $pdfBytes = $this->pdfAttachmentBytes;
            $mail->withSymfonyMessage(static function (Email $message) use ($pdfBytes): void {
                MessageSize::checkSesAttachments($message, $pdfBytes);
            });
        }

        $mail->markdown('mail.form.email-notification', $this->getMailData());

        return $this->images?->embed($mail, $this->pdfAttachmentBytes) ?? $mail;
    }

    /**
     * Attach PDFs for selected templates when integration has pdf_template_ids.
     */
    private function attachPdfTemplatesIfRequested(MailMessage $mail): void
    {
        $this->pdfAttachmentBytes = 0;
        $form = $this->event->form;

        $templateIds = $this->integrationData->pdf_template_ids ?? [];
        if (! is_array($templateIds) || count($templateIds) === 0) {
            return;
        }
        $templateIds = array_values(array_unique(array_slice($templateIds, 0, self::MAX_PDF_ATTACHMENTS)));

        $submissionId = $this->event->data['submission_id'] ?? null;
        if (! $submissionId) {
            return;
        }

        $submission = FormSubmission::where('form_id', $form->id)->where('id', $submissionId)->first();
        if (! $submission) {
            return;
        }

        $cacheService = app(PdfCacheService::class);
        $generator = app(PdfGeneratorService::class);
        $totalBytes = 0;

        foreach ($templateIds as $templateId) {
            $template = PdfTemplate::where('form_id', $form->id)->find($templateId);
            if (! $template) {
                continue;
            }
            try {
                $pdfPath = $cacheService->getOrGenerateFromTemplate($form, $submission, $template, $generator);
                $content = Storage::get($pdfPath);
                if (is_string($content)) {
                    $nextSize = strlen($content);
                    if (($totalBytes + $nextSize) > self::MAX_TOTAL_ATTACHMENT_BYTES) {
                        logger()->warning('Skipping PDF email attachment: total size limit exceeded', [
                            'form_id' => $form->id,
                            'submission_id' => $submission->id,
                            'template_id' => $template->id,
                            'limit_bytes' => self::MAX_TOTAL_ATTACHMENT_BYTES,
                        ]);
                        continue;
                    }

                    $filename = $template->resolveFilename($form, $submission);
                    $mail->attachData($content, $filename, ['mime' => 'application/pdf']);
                    $totalBytes += $nextSize;
                    $this->pdfAttachmentBytes += $nextSize;
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }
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

    private function getReplyToEmail(string $default): string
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

    private function parseReplyTo(string $replyTo): string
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

    private static function addCustomHeaders(Email $message, FormSubmitted $event): void
    {
        $formId = $event->form->id;
        $submissionId = $event->data['submission_id'] ?? 'unknown';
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
        $fields = $this->formatSubmissionData();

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
            function ($match) use ($alignments): string {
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

                usort($replacements, fn ($left, $right): int => $right['offset'] <=> $left['offset']);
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
        return (bool) filter_var($email, FILTER_VALIDATE_EMAIL);
    }
}
