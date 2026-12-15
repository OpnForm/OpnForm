<?php

namespace App\Notifications;

use App\Support\PublicSiteLocale;
use Illuminate\Auth\Notifications\ResetPassword as Notification;
use Illuminate\Notifications\Messages\MailMessage;

class ResetPassword extends Notification
{
    public function __construct($token)
    {
        parent::__construct($token);

        $this->locale(config('app.self_hosted') ? 'en' : PublicSiteLocale::language(app()->getLocale()));
    }

    /**
     * Build the mail representation of the notification.
     *
     * @param  mixed  $notifiable
     * @return \Illuminate\Notifications\Messages\MailMessage
     */
    public function toMail($notifiable): MailMessage
    {
        $locale = $this->locale;
        $path = PublicSiteLocale::path('/password/reset/'.$this->token, $locale);

        return (new MailMessage())
            ->subject(trans('passwords.reset_mail_subject', [], $locale))
            ->line(trans('passwords.reset_mail_intro', [], $locale))
            ->action(trans('passwords.reset_mail_action', [], $locale), front_url($path).'?email='.urlencode($notifiable->email))
            ->line(trans('passwords.reset_mail_outro', [], $locale));
    }
}
