<?php

namespace App\Jobs\Auth;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Password;

class SendPasswordResetLink implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public string $locale = 'en';

    public function __construct(public string $email, string $locale = 'en')
    {
        $this->locale = $locale;
    }

    public function handle(): void
    {
        $previousLocale = app()->getLocale();
        app()->setLocale($this->locale);

        try {
            Password::broker()->sendResetLink(['email' => $this->email]);
        } finally {
            app()->setLocale($previousLocale);
        }
    }
}
