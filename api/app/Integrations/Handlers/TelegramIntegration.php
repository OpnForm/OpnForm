<?php

namespace App\Integrations\Handlers;

use App\Models\Forms\Form;
use App\Models\Integration\FormIntegrationsEvent;
use App\Open\MentionParser;
use App\Service\Forms\FormSubmissionFormatter;
use App\Service\Forms\SubmissionUrlService;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Arr;

class TelegramIntegration extends AbstractIntegrationHandler
{
    protected const string TELEGRAM_API_BASE = 'https://api.telegram.org/bot';

    public static function getValidationRules(?Form $form): array
    {
        return [
            'include_submission_data' => 'boolean',
            'include_hidden_fields_submission_data' => ['nullable', 'boolean'],
            'link_open_form' => 'boolean',
            'link_edit_form' => 'boolean',
            'views_submissions_count' => 'boolean',
            'link_edit_submission' => 'boolean'
        ];
    }

    protected function getChatId(): ?string
    {
        return $this->provider?->provider_user_id;
    }

    protected function getWebhookUrl(): ?string
    {
        $token = config('services.telegram.bot_token');
        if (!is_string($token) || !trim($token)) {
            return null;
        }
        return self::TELEGRAM_API_BASE . $token . '/sendMessage';
    }

    protected function shouldRun(): bool
    {
        return $this->configurationSkipReason() === null && parent::shouldRun();
    }

    protected function skipReason(): string
    {
        return $this->configurationSkipReason() ?? parent::skipReason();
    }

    private function configurationSkipReason(): ?string
    {
        $chatId = trim($this->getChatId() ?? '');
        return match (true) {
            !$this->getWebhookUrl() => 'Telegram bot token is missing. No request was sent.',
            !$this->formIntegration->oauth_id || !$chatId => 'Telegram chat is missing. No request was sent.',
            !$this->form->workspace?->hasFeature('integrations.telegram') => 'Telegram is unavailable for this workspace. No request was sent.',
            default => null,
        };
    }

    protected function getWebhookData(): array
    {
        $settings = (array) $this->integrationData;
        $messageParts = [];

        $formatter = (new FormSubmissionFormatter($this->form, $this->submissionData))
            ->outputStringsOnly()
            ->useSignedUrlForFiles();
        if (Arr::get($settings, 'include_hidden_fields_submission_data', false)) {
            $formatter->showHiddenFields();
        }
        $formattedData = $formatter->getFieldsWithValue();

        $mentionMessage = Arr::get($settings, 'message', 'New form submission');
        $parsedMentionMessage = (new MentionParser($mentionMessage, $formattedData))->parse();
        $messageParts[] = $this->escapeMarkdownV2($parsedMentionMessage);

        if (Arr::get($settings, 'include_submission_data', true)) {
            $messageParts[] = "\n\n📝 *Submission Details:*";
            foreach ($formattedData as $field) {
                $fieldName = ucfirst($field['name']);
                $fieldValue = is_array($field['value']) ? implode(', ', $field['value']) : $field['value'];
                $messageParts[] = "*" . $this->escapeMarkdownV2($fieldName) . "*: " . $this->escapeMarkdownV2($fieldValue ?? '');
            }
        }

        if (Arr::get($settings, 'views_submissions_count', true)) {
            $messageParts[] = "\n📊 *Form Statistics:*";
            $messageParts[] = "👀 *Views*: " . (string) $this->form->views_count;
            $messageParts[] = "🖊️ *Submissions*: " . (string) $this->form->submissions_count;
        }

        $links = [];
        if (Arr::get($settings, 'link_open_form', true)) {
            $url = $this->escapeMarkdownV2($this->form->share_url);
            $links[] = "[🔗 Open Form](" . $url . ")";
        }
        if (Arr::get($settings, 'link_edit_form', true)) {
            $url = $this->escapeMarkdownV2(front_url('forms/' . $this->form->slug . '/show'));
            $links[] = "[✍️ Edit Form](" . $url . ")";
        }
        if (Arr::get($settings, 'link_edit_submission', true) && $this->form->editable_submissions) {
            $editUrl = SubmissionUrlService::buildEditUrl($this->form, $this->submissionData['submission_id']);
            $buttonText = $this->escapeMarkdownV2($this->form->editable_submissions_button_text);
            $url = $this->escapeMarkdownV2($editUrl);
            $links[] = "[✍️ " . $buttonText . "](" . $url . ")";
        }
        if (count($links) > 0) {
            $messageParts[] = "\n" . implode("\n", $links);
        }

        $finalMessageText = implode("\n", $messageParts);

        $payload = [
            'chat_id' => $this->getChatId(),
            'text' => $finalMessageText,
            'parse_mode' => 'MarkdownV2'
        ];

        return $payload;
    }

    /**
     * Escape special characters for Telegram MarkdownV2 format
     * @see https://core.telegram.org/bots/api#markdownv2-style
     */
    protected function escapeMarkdownV2(string $text): string
    {
        $specialChars = ['_', '*', '[', ']', '(', ')', '~', '`', '>', '#', '+', '-', '=', '|', '{', '}', '.', '!'];
        $text = str_replace('\\', '\\\\', $text);
        return str_replace($specialChars, array_map(fn ($char): string => '\\' . $char, $specialChars), $text);
    }

    public static function isOAuthRequired(): bool
    {
        return true;
    }

    public function handle(): ?Response
    {
        if (!$this->shouldRun()) {
            return null;
        }

        return Http::withoutRedirecting()->post($this->getWebhookUrl(), $this->getWebhookData());
    }

    protected function httpOutcome(Response $response): array
    {
        if (!$response->successful()) {
            return parent::httpOutcome($response);
        }

        return match ($response->json('ok')) {
            true => parent::httpOutcome($response),
            false => [
                'status' => FormIntegrationsEvent::STATUS_ERROR,
                'data' => ['status' => $response->status(), 'message' => FormIntegrationsEvent::TELEGRAM_REJECTED],
            ],
            default => [
                'status' => 'unknown',
                'data' => ['status' => $response->status(), 'message' => FormIntegrationsEvent::TELEGRAM_UNCONFIRMED],
            ],
        };
    }
}
