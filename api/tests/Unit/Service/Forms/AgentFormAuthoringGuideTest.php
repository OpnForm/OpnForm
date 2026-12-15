<?php

use App\Service\AI\Prompts\Form\GenerateFormFieldsPrompt;
use App\Service\AI\Prompts\Form\GenerateFormPrompt;
use App\Service\Forms\AgentFormAuthoringGuide;

uses(Tests\TestCase::class);

beforeEach(fn (): null => config(['services.openai.api_key' => 'offline-unused-test-token']));

it('provides one shared authoring baseline to MCP resources and native prompts', function (): void {
    $reference = AgentFormAuthoringGuide::reference();
    $completePrompt = AgentFormAuthoringGuide::completeFormPrompt();
    $fieldsPrompt = AgentFormAuthoringGuide::fieldsPrompt();

    expect($reference)
        ->toHaveKeys(['objective', 'rules', 'validation'])
        ->and($reference['rules'])->toHaveKeys(['context', 'copy', 'fields', 'layout', 'completion', 'integrity'])
        ->and($completePrompt)->toContain(
            'respondent-facing labels in sentence case with natural spaces',
            'never expose full_name, contact_email',
            'sanitized HTML, never Markdown',
            'Use placeholders only for a useful example or expected format',
            'Use a contextual submit label',
            'Do not invent legal consent',
        )
        ->and($fieldsPrompt)->toContain('pair at most two related short fields on a row')
        ->and($fieldsPrompt)->not->toContain('Use a contextual submit label');
});

it('injects the shared authoring baseline into native form prompts', function (): void {
    $formPrompt = new class ('Create a contact form') extends GenerateFormPrompt {
        public function compiled(): string
        {
            return $this->buildPrompt();
        }
    };

    $fieldsPrompt = new class ('Add contact details', 'Contact form') extends GenerateFormFieldsPrompt {
        public function compiled(): string
        {
            return $this->buildPrompt();
        }
    };

    expect($formPrompt->compiled())
        ->toContain('Form authoring quality baseline')
        ->toContain('Use a contextual submit label')
        ->not->toContain('{authoringGuidelines}')
        ->and($fieldsPrompt->compiled())
        ->toContain('respondent-facing labels in sentence case with natural spaces')
        ->toContain('sanitized HTML, never Markdown')
        ->not->toContain('{authoringGuidelines}');
});
