<?php

namespace App\Events\Forms;

use App\Models\Forms\Form;
use Carbon\Carbon;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class FormSubmitted
{
    use Dispatchable;
    use InteractsWithSockets;
    use SerializesModels;

    public $form;

    public $data;

    public array $meta;

    public ?float $submittedAt = null;
    public ?string $completedAt = null;
    public bool $isResubmission = false;
    public ?float $sheetsColumnCheckDeadline = null;

    /** When the submission was made, if earlier than this event, e.g. when an integration is retried */
    public ?\DateTimeInterface $submissionMadeAt = null;

    /**
     * Create a new event instance.
     *
     * @return void
     */
    public function __construct(Form $form, array $data, array $meta = [])
    {
        $this->form = $form;
        $this->data = $data;
        $this->meta = $meta;
        $this->submittedAt = (float) now()->format('U.u');
    }

    /** When the submission was made: logic on the current time is decided as at this moment */
    public function submissionTime(): ?Carbon
    {
        if ($this->submissionMadeAt !== null) {
            return Carbon::instance($this->submissionMadeAt);
        }

        return $this->submittedAt === null ? null : Carbon::createFromTimestampMs((int) round($this->submittedAt * 1000));
    }
}
