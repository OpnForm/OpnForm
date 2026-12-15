<?php

namespace App\Notifications\Forms;

use App\Events\Forms\FormSubmitted;
use App\Open\MentionParser;
use App\Service\Branding\BrandingPolicy;
use App\Service\Billing\Feature;
use App\Service\Forms\FormSubmissionFormatter;
use App\Service\Forms\SubmissionUrlService;
use App\Service\Formulas\ComputedVariableEvaluator;
use App\Service\Integrations\Email\InlineImages;
use App\Service\Integrations\Email\MessageSize;
use App\Service\Integrations\Email\PdfAttachments;
use App\Service\Integrations\Email\QuillImageAlignment;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Symfony\Component\Mime\Email;

class FormEmailNotification extends Notification
{
    public ?string $emailTransport = null;
    public ?array $emailTracking = null;
    public MessageSize $size;
    private readonly InlineImages $images;
    private readonly PdfAttachments $pdfs;

    public function __construct(public readonly FormSubmitted $event, private readonly mixed $integrationData)
    {
        $this->size = new MessageSize();
        $this->images = new InlineImages($event->form->id);
        $this->pdfs = new PdfAttachments($event);
    }

    public function forRecipient(string $eventId, string $recipientId): self
    {
        // Share the prepared files, but keep the size and outcome specific to this attempt.
        $notification = clone $this;
        $notification->size = new MessageSize();
        $notification->emailTracking = ['event' => $eventId, 'recipient' => $recipientId];
        return $notification;
    }

    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        $mailer = $this->getMailer();
        $computed = ComputedVariableEvaluator::evaluateForSubmission($this->event->form, $this->event->data);
        $mail = $this->buildEnvelope($mailer, $computed);

        $this->size->checkTemplate($this->integrationData->email_content ?? '');
        $content = $this->getEmailContent($computed);
        $this->size->reserveForRendering($content);

        // Reserve selected PDFs first. Inline images can use the remaining space.
        $templateIds = $this->integrationData->pdf_template_ids ?? [];
        $pdfLinks = $this->pdfs->attach($mail, $this->size, is_array($templateIds) ? $templateIds : []);
        $fields = ($this->integrationData->include_submission_data ?? false) ? $this->formatSubmissionData() : [];
        if ($fields && ($this->integrationData->embed_uploaded_images ?? false)) {
            $fields = $this->images->embed($mail, $fields, $this->size);
        }

        return $mail
            ->markdown('mail.form.email-notification', $this->getMailData($content, $fields, $pdfLinks))
            ->withSymfonyMessage(function (Email $message) use ($mailer): void {
                $this->emailTransport = config("mail.mailers.$mailer.transport", $mailer);
                $this->addCustomHeaders($message);
                $this->size->check($message, $this->emailTransport);
            });
    }

    private function buildEnvelope(string $mailer, array $computed): MailMessage
    {
        $fields = $this->formatSubmissionData(createLinks: false, forMentionParsing: true);
        $parse = static fn (string $value): string => (new MentionParser($value, $fields, $computed))->parseAsText();
        $replyTo = $this->integrationData->reply_to ?? null;
        $replyTo = $replyTo ? $parse($replyTo) : null;

        return (new MailMessage())
            ->mailer($mailer)
            ->replyTo($replyTo && self::validateEmail($replyTo) ? $replyTo : $this->event->form->creator->email)
            ->from($this->getFromEmail(), $parse($this->integrationData->sender_name ?? config('app.name')))
            ->subject($parse($this->integrationData->subject ?? 'New form submission'));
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
            && self::validateEmail($this->integrationData->sender_email)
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

    private function addCustomHeaders(Email $message): void
    {
        if ($this->emailTracking) {
            $message->getHeaders()->addTextHeader('X-Form-Email-Event-ID', $this->emailTracking['event']);
            $message->getHeaders()->addTextHeader('X-Form-Email-Recipient-ID', $this->emailTracking['recipient']);
        }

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

    private function getMailData(string $emailContent, array $fields, array $pdfLinks): array
    {
        $form = $this->event->form;
        $hasAdvancedEmailCustomization = $form->workspace?->hasFeature(Feature::EMAIL_ADVANCED) ?? false;

        $emailAppearance = $hasAdvancedEmailCustomization ? [
            'logoUrl' => $this->integrationData->logo_url ?? null,
            'fontFamily' => $this->integrationData->font_family ?? null,
            'fontColor' => $this->integrationData->font_color ?? null,
            'outerBackgroundColor' => $this->integrationData->outer_background_color ?? null,
            'innerBackgroundColor' => $this->integrationData->inner_background_color ?? null,
        ] : [];

        return [
            'emailContent' => $emailContent,
            'fields' => $fields,
            'pdfLinks' => $pdfLinks,
            'form' => $form,
            'integrationData' => $this->integrationData,
            'noBranding' => app(BrandingPolicy::class)->canRemoveFormBranding($form),
            'submission_id' => $this->getEncodedSubmissionId(),
            'emailAppearance' => $emailAppearance,
        ];
    }

    private function getEmailContent(array $computed): string
    {
        $parser = new MentionParser(
            $this->integrationData->email_content ?? '',
            $this->formatSubmissionData(forMentionParsing: true),
            $computed
        );
        return QuillImageAlignment::inline($parser->parse());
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
