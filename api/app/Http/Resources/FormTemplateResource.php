<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\Template
 */
class FormTemplateResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     */
    public function toArray($request): array
    {
        return array_merge(parent::toArray($request), [
            'is_new' => $this->created_at->isAfter(now()->subDays(7)),
        ]);
    }
}
