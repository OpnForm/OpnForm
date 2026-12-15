<?php

namespace App\Models\Integration;

use App\Integrations\Handlers\ZapierIntegration;
use App\Models\Forms\Form;
use App\Service\Security\PublicWebhookUrl;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Support\Facades\Http;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class FormZapierWebhook extends Model
{
    use HasFactory;
    use SoftDeletes;

    protected $table = 'form_zapier_webhooks';

    protected $fillable = [
        'form_id',
        'hook_url',
    ];

    /**
     * Relationships
     *
     * @return BelongsTo<Form, $this>
     */
    public function form(): BelongsTo
    {
        return $this->belongsTo(Form::class);
    }

    public function triggerHook(array $data): void
    {
        Http::throw()->withOptions(PublicWebhookUrl::requestOptions($this->hook_url))->post(
            $this->hook_url,
            ZapierIntegration::formatWebhookData($this->form, $data)
        );
    }
}
