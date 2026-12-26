<?php

namespace App\Http\Controllers\Forms\Integration;

use App\Http\Controllers\Controller;
use App\Http\Requests\Integration\Zapier\StoreFormZapierWebhookRequest;
use App\Models\Integration\FormZapierWebhook;
use Illuminate\Http\JsonResponse;

class FormZapierWebhookController extends Controller
{
    /**
     * Controller for Zappier webhook subscriptions.
     */
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function store(StoreFormZapierWebhookRequest $request): JsonResponse
    {
        $hook = $request->instanciateHook();
        $this->authorize('store', $hook);

        $hook->save();

        return $this->success([
            'message' => 'Webhook created.',
            'hook' => ['id' => $hook->id],
        ]);
    }

    public function delete($id): JsonResponse
    {
        $hook = FormZapierWebhook::findOrFail($id);
        $this->authorize('delete', $hook);

        $hook->delete();

        return $this->success([
            'message' => 'Webhook deleted.',
        ]);
    }
}
