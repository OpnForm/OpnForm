<?php

namespace App\Notifications\Subscription;

use App\Models\LicenseKey;
use App\Support\PublicSiteLocale;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class LicenseKeyNotification extends Notification
{
    use Queueable;

    public function __construct(private readonly LicenseKey $licenseKey, string $language = 'en')
    {
        $this->locale(PublicSiteLocale::language($language));
    }

    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        $copy = fn (string $key): string => trans('license.'.$key, [], $this->locale);

        return (new MailMessage())
            ->subject($copy('subject'))
            ->greeting($copy('greeting'))
            ->line($copy('intro'))
            ->line('**'.$copy('key_label').'**')
            ->line('`' . $this->licenseKey->license_key . '`')
            ->line('**'.$copy('activation_heading').'**')
            ->line('1. '.$copy('copy_key'))
            ->line('2. '.$copy('return_to_instance'))
            ->line('3. '.$copy('open_settings'))
            ->line('4. '.$copy('activate_key'));
    }
}
