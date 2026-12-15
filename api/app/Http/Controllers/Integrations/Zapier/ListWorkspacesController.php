<?php

namespace App\Http\Controllers\Integrations\Zapier;

use App\Http\Resources\Zapier\WorkspaceResource;
use App\Models\Workspace;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\Auth;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ListWorkspacesController
{
    use AuthorizesRequests;

    public function __invoke(): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Workspace::class);

        return WorkspaceResource::collection(
            Auth::user()->workspaces()->get()
        );
    }
}
