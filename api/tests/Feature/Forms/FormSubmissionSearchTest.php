<?php

use App\Mcp\Servers\OpnFormServer;
use App\Mcp\Tools\ListSubmissionsTool;
use App\Models\Forms\FormSubmission;
use Illuminate\Support\Facades\DB;

it('paginates matching response values within the requested form and status', function (string $channel, string $search) {
    $user = $this->actingAsUser();
    $workspace = createUserWorkspace($user);
    $form = createForm($user, $workspace, ['enable_partial_submissions' => true]);
    $field = $form->properties[0]['id'];

    $this->travel(-1)->minutes();
    $oldest = $form->submissions()->create(['data' => [$field => 'Match 0']]);
    $this->travelBack();

    $form->submissions()->create(['data' => [$field => 'Another Match', $form->properties[2]['id'] => 0]]);
    $form->submissions()->create(['data' => ['Match0' => 'unrelated', 'checked' => false]]);
    $form->submissions()->create([
        'data' => [$field => 'Partial Match 0'],
        'status' => FormSubmission::STATUS_PARTIAL,
    ]);
    createForm($user, $workspace)->submissions()->create(['data' => [$field => 'Outside Match 0']]);

    foreach (['[]', '["Match 0"]', '"Match 0"', '0', 'false', 'null'] as $json) {
        DB::table('form_submissions')->insert(['form_id' => $form->id, 'data' => $json]);
    }

    $params = ['search' => $search, 'status' => 'completed', 'page' => 2, 'per_page' => 1];

    if ($channel === 'http') {
        $this->getJson(route('open.forms.submissions.index', ['form' => $form, ...$params]))
            ->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $oldest->id);
    } else {
        OpnFormServer::actingAs($user, 'oauth')->tool(ListSubmissionsTool::class, ['form_id' => $form->id, ...$params])
            ->assertOk()
            ->assertStructuredContentPath('pagination.total', 2)
            ->assertStructuredContentPath('pagination.page', 2)
            ->assertStructuredContentCount(1, 'submissions')
            ->assertStructuredContentPath('submissions.0.id', $oldest->id);
    }

    expect($form->submissions()->count())->toBe(10);
})->with(['http', 'mcp'])->with(['Match', '0']);
