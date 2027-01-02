<?php

namespace App\Integrations\Handlers;

use App\Models\Forms\Form;
use App\Models\Integration\FormIntegration;
use Illuminate\Support\Facades\Log;
use App\Open\MentionParser;
use App\Service\Billing\Feature;
use App\Service\Forms\FormSubmissionFormatter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Auth;

class EmailIntegration extends AbstractIntegrationHandler
{
    use TracksEmailIntegration;

    public const int RISKY_USERS_LIMIT = 120;
    public const int MAX_PDF_ATTACHMENTS = 3;

    public static function getValidationRules(?Form $form): array
    {
        $rules = [
            'send_to' => ['bail', 'required', 'string'],
            'sender_name' => 'required',
            'sender_email' => 'email|nullable',
            'subject' => 'required',
            'email_content' => 'required',
            'include_submission_data' => 'boolean',
            'include_hidden_fields_submission_data' => ['nullable', 'boolean'],
            'embed_uploaded_images' => ['nullable', 'boolean'],
            'reply_to' => 'nullable',
            'link_edit_submission' => ['nullable', 'boolean'],
            'logo_url' => ['nullable', 'url', 'starts_with:https://'],
            'font_family' => ['nullable', 'string', 'max:255'],
            'font_color' => ['nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'outer_background_color' => ['nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'inner_background_color' => ['nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'pdf_template_ids' => ['nullable', 'array', 'max:' . self::MAX_PDF_ATTACHMENTS],
            'pdf_template_ids.*' => ['integer', Rule::exists('pdf_templates', 'id')->where('form_id', $form->id)],
        ];

        if ($form->workspace?->hasFeature(Feature::EMAIL_ADVANCED) || config('app.self_hosted')) {
            return $rules;
        }

        // Free plan users can only send to a single email address (avoid spam)
        $rules['send_to'][] = function ($attribute, $value, $fail): void {
            $value = self::normalizeLiteralRecipient($value);
            if (count(explode("\n", trim($value))) > 1 || count(explode(',', $value)) > 1) {
                $fail('You can only send to a single email address on the free plan. Please upgrade to the Pro plan to create a new integration.');
            }
        };

        // Free plan users can only send to their own email address
        $rules['send_to'][] = function ($attribute, $value, $fail): void {
            $currentUser = Auth::user();
            $userEmail = $currentUser->email;
            $sendToEmail = trim(self::normalizeLiteralRecipient($value));

            if ($sendToEmail !== $userEmail) {
                $fail("You can only send email notification to your own email address ({$userEmail}). Please upgrade to the Pro plan to send to other email addresses.");
            }
        };

        // Free plan users can only have a single email integration per form (avoid spam)
        if (!request()->route('integrationid')) {
            $existingEmailIntegrations = FormIntegration::where('form_id', $form->id)
                ->where('integration_id', 'email')
                ->count();
            if ($existingEmailIntegrations > 0) {
                throw ValidationException::withMessages([
                    'data.send_to' => ['Free users are limited to 1 email integration per form.']
                ]);
            }
        }

        return $rules;
    }

    public static function formatData(array $data): array
    {
        $data['data']['send_to'] = self::normalizeLiteralRecipient($data['data']['send_to']);

        return $data;
    }

    private static function normalizeLiteralRecipient(string $value): string
    {
        // A contenteditable line break can be stored with non-breaking space padding.
        $padding = '(?:\s|&nbsp;|\xC2\xA0)*+';
        $lineBreak = '<br\s*/?>';
        $emptyBlock = "<div>{$padding}{$lineBreak}{$padding}</div>";
        $address = preg_replace(
            "~(?:(?:{$lineBreak}|{$emptyBlock}){$padding})+\z~i",
            '',
            $value,
            -1,
            $removedBreaks
        );

        if ($address === null || !$removedBreaks) {
            return $value;
        }

        // Try each padding run once, even when a pasted value contains a long run.
        $address = preg_replace("~(?<!\s)(?<!&nbsp;)(?<!\xC2\xA0){$padding}\z~i", '', $address);
        $address = trim($address ?? '');

        return filter_var($address, FILTER_VALIDATE_EMAIL) ? $address : $value;
    }

    protected function shouldRun(): bool
    {
        return $this->integrationData?->send_to && parent::shouldRun();
    }

    // To avoid phishing abuse we limit this feature for risky users
    private function riskLimitReached(): bool
    {
        // This is a per-workspace limit for risky workspaces
        if ($this->form->workspace->is_risky) {
            if ($this->form->workspace->submissions_count >= self::RISKY_USERS_LIMIT) {
                Log::channel('slack_alerts')->error('🚨 Dangerous new user detected! Attempting many email sending.', [
                    'form_id' => $this->form->id,
                    'workspace_id' => $this->form->workspace->id,
                ]);

                return true;
            }
        }

        return false;
    }

    public function handle(): null
    {
        if (!$this->emailTrackingId) {
            $this->run();
            return null;
        }
        if (!$this->shouldRun()) {
            $this->emailSkipped('No email sent: integration conditions were not met or recipients were not configured.');
            return null;
        }

        if ($this->riskLimitReached()) {
            app(\App\Service\Integrations\EmailDeliveryTracker::class)->outcome(
                $this->emailTrackingId,
                'error',
                'Email sending is blocked by account restrictions. Contact support to review the account.'
            );
            return null;
        }

        if ($this->form->workspace?->hasFeature(Feature::EMAIL_ADVANCED)) {
            $formatter = (new FormSubmissionFormatter($this->form, $this->submissionData))->outputStringsOnly()->showHiddenFields();
            $parser = new MentionParser(
                $this->integrationData?->send_to,
                $formatter->getFieldsWithValue(),
                $this->getComputedValues()
            );
            $entries = $parser->parseRecipientEntriesWithSource();
            $recipients = array_column($entries, 0);
            $addresses = fn (bool $fromAnswers): array => array_map('trim', array_column(
                array_filter($entries, fn ($entry): bool => $entry[1] === $fromAnswers),
                0
            ));
            // An address taken from the answers, such as the respondent's, gets no internal answers,
            // unless it is also written in the template as one of the team's
            $respondentAddresses = array_values(array_diff($addresses(true), $addresses(false)));
        } else {
            $recipients = preg_split("/\r\n|\n|\r/", self::normalizeLiteralRecipient($this->integrationData->send_to));
        }

        $this->sendTrackedEmails($recipients, $respondentAddresses ?? []);

        return null;
    }
}
