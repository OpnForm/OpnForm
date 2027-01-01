<?php

namespace App\Service\Branding;

use App\Enums\SettingsKey;
use App\Models\Setting;
use App\Service\License\LicenseService;
use Illuminate\Notifications\Messages\MailMessage;

final readonly class InstanceBranding
{
    public const array DEFAULTS = [
        'name' => null,
        'logo_url' => null,
        'favicon_url' => null,
        'support_url' => null,
        'hide_attribution' => false,
        'hide_docs' => false,
        'hide_templates' => false,
        'hide_community' => false,
        'hide_promotions' => false,
        'brand_emails' => false,
        'hide_email_promotions' => false,
    ];

    public function __construct(private LicenseService $license)
    {
    }

    public function available(): bool
    {
        return config('app.self_hosted') && $this->license->hasAppFeature('white_label');
    }

    public function effective(): array
    {
        if (!$this->available()) {
            return self::DEFAULTS;
        }

        $stored = Setting::get(SettingsKey::INSTANCE_BRANDING) ?? [];

        return array_intersect_key($stored, self::DEFAULTS) + self::DEFAULTS;
    }

    public function email(): array
    {
        $settings = $this->effective();

        return $settings['brand_emails'] ? $settings : self::DEFAULTS;
    }

    public function brandNotification(MailMessage $mail): MailMessage
    {
        $name = $this->email()['name'];
        if ($name) {
            $mail->from(config('mail.from.address'), $name)->salutation('Regards, ' . $name);
        }

        return $mail;
    }

    public function save(array $settings): void
    {
        Setting::set(SettingsKey::INSTANCE_BRANDING, $settings);
    }
}
