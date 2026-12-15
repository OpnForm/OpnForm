<?php

namespace App\Models\Forms;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FormView extends Model
{
    use HasFactory;

    public const int COUNTRY_ENRICHMENT_WINDOW_SECONDS = 300;

    protected $fillable = ['meta'];

    protected function casts(): array
    {
        return [
            'meta' => 'array',
        ];
    }

    /**
     * RelationShips
     *
     * @return BelongsTo<Form, $this>
     */
    public function form(): BelongsTo
    {
        return $this->belongsTo(Form::class);
    }
}
