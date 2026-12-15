<?php

namespace App\Service;

use App\Models\Workspace;
use Illuminate\Database\Eloquent\Collection;

class WorkspaceHelper
{
    public function __construct(public Workspace $workspace)
    {
    }

    public function getAllUsers(): Collection
    {
        return $this->workspace->users()->withPivot('role')->get();
    }

    public function getAllInvites(): Collection
    {
        return $this->workspace->invites()->get();
    }
}
