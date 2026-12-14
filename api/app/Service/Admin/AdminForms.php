<?php

namespace App\Service\Admin;

use App\Models\Forms\Form;
use App\Models\User;
use Illuminate\Http\JsonResponse;

class AdminForms
{
    use AdminResponses;
    public function getDeletedForms(User $user): JsonResponse
    {
        $deletedForms = $user->forms()->with('creator')->onlyTrashed()->get()->map(function ($form): array {
            return  [
                "id" => $form->id,
                "slug" => $form->slug,
                "title" => $form->title,
                "created_by" => $form->creator->email,
                "deleted_at" => $form->deleted_at->format('Y-m-d'),
            ];
        });
        return $this->success(['forms' =>  $deletedForms]);
    }

    public function restoreDeletedForm(string $slug): JsonResponse
    {
        $form = Form::onlyTrashed()->whereSlug($slug)->firstOrFail();
        if (request()->attributes->has('admin_api_action_id')) {
            abort_unless(User::findOrFail(request()->integer('user_id'))->forms()->withTrashed()->where('forms.id', $form->id)->exists(), 404);
        }
        $form->restore();

        AdminOperations::log('Restore deleted form', [
            'form_id' => $form->id,
        ]);

        return  $this->success(['message' => 'Form restored successfully']);
    }
}
