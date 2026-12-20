<?php

namespace App\Mail\Forms;

use App\Mail\OpenFormMail;
use App\Models\Forms\Form;
use App\Service\Branding\InstanceBranding;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\SerializesModels;

class FormCreationConfirmationMail extends OpenFormMail implements ShouldQueue
{
    use Queueable;
    use SerializesModels;

    /**
     * Create a new message instance.
     *
     * @return void
     */
    public function __construct(public Form $form)
    {
        //
    }

    /**
     * Build the message.
     *
     * @return $this
     */
    public function build(): static
    {
        $name = app(InstanceBranding::class)->email()['name'];
        if ($name) {
            $this->from(config('mail.from.address'), $name);
        }

        return $this
            ->markdown('mail.form.created', [
                'form' => $this->form,
            ])->subject('Your form was created!');
    }
}
