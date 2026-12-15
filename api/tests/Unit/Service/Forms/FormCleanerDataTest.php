<?php

use App\Models\Forms\Form;
use App\Service\Forms\FormCleaner;

uses(Tests\TestCase::class);

it('sanitizes raw MCP form data with the same common cleaner', function (): void {
    $cleaned = app(FormCleaner::class)->processData([
        'title' => 'MCP draft',
        'properties' => [
            [
                'id' => 'intro',
                'name' => 'Introduction',
                'type' => 'nf-text',
                'content' => '<script>alert(1)</script><p>Safe introduction</p>',
            ],
            [
                'id' => 'custom-code',
                'name' => 'Custom code',
                'type' => 'nf-code',
                'content' => '<script>window.example = true</script>',
            ],
        ],
    ])->getData();

    expect($cleaned['properties'])->toHaveCount(1)
        ->and($cleaned['properties'][0]['content'])->not->toContain('<script>')
        ->and($cleaned['properties'][0]['content'])->toContain('Safe introduction');
});

it('uses the verified domain of an eligible target form only when the update omits the domain', function (bool $clearDomain): void {
    config(['app.self_hosted' => false, 'custom-domains.enabled' => true]);
    $user = $this->actingAsBusinessUser();
    $workspace = $this->createUserWorkspace($user);
    $workspace->forceFill(['custom_domains' => ['forms.example.test']])->save();
    $form = new Form(['custom_domain' => 'forms.example.test']);
    $form->setRelation('workspace', $workspace);

    $cleaned = app(FormCleaner::class)->processData([
        ...($clearDomain ? ['custom_domain' => null] : []),
        'properties' => [
            [
                'id' => 'custom-code',
                'name' => 'Custom code',
                'type' => 'nf-code',
                'content' => '<script>window.example = true</script>',
            ],
        ],
    ], $form)->getData();

    expect(array_column($cleaned['properties'], 'type'))->toBe($clearDomain ? [] : ['nf-code']);
})->with([false, true]);
