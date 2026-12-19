<?php

namespace App\Mail;

use App\Models\UserInvite;
use App\Service\Branding\InstanceBranding;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class UserInvitationEmail extends Mailable implements ShouldQueue
{
    use Queueable;
    use SerializesModels;

    public function __construct(public UserInvite $invite)
    {
    }

    /**
     * Build the message.
     *
     * @return $this
     */
    public function build(): static
    {
        $workspaceName = $this->invite->workspace->name;
        $brand = app(InstanceBranding::class)->email();
        $appName = $brand['name'] ?? 'OpnForm';
        if ($brand['name']) {
            $this->from(config('mail.from.address'), $appName);
        }

        return $this
            ->markdown('mail.user.invitation', [
                'appName' => $appName,
                'workspaceName' => $workspaceName,
                'inviteLink' => $this->invite->getLink(),
            ])->subject('You are invited to join ' . $workspaceName . ' on ' . $appName);
    }
}
