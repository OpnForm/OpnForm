<?php

namespace App\Http\Controllers\Integrations\Zapier;

use App\Http\Requests\Zapier\ListFormsRequest;
use App\Http\Resources\Zapier\FormResource;
use App\Models\Forms\Form;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ListFormsController
{
    use AuthorizesRequests;

    public function __invoke(ListFormsRequest $request): AnonymousResourceCollection
    {
        $workspace = $request->workspace();

        $this->authorize('ownsWorkspace', $workspace);
        $this->authorize('viewAny', Form::class);

        return FormResource::collection(
            $workspace->forms()->get()
        );
    }
}
