<?php

namespace App\Notifications;

use App\Service\Branding\InstanceBranding;
use App\Support\PublicSiteLocale;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class OidcAccountLinked extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $domain)
    {
        $this->locale(config('app.self_hosted') ? 'en' : PublicSiteLocale::language(app()->getLocale()));
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return app(InstanceBranding::class)->brandNotification(new MailMessage())
            ->subject(trans('auth.oidc_linked_subject', [], $this->locale))
            ->line(trans('auth.oidc_linked_intro', ['domain' => $this->domain], $this->locale))
            ->line(trans('auth.oidc_linked_help', [], $this->locale));
    }
}
