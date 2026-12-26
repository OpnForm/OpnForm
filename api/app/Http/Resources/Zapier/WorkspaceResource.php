<?php

declare(strict_types=1);

namespace App\Http\Resources\Zapier;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property \App\Models\Workspace $resource
 */
class WorkspaceResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->resource->id,
            'name' => $this->resource->name,
        ];
    }
}
