<?php

namespace App\Http\Requests;

use App\Models\Forms\Form;
use App\Service\Forms\SubmissionAttribution;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class FormSubmissionExportRequest extends FormRequest
{
    public Form $form;

    public function __construct(Request $request)
    {
        $this->form = $request->route('form');
    }

    public function authorize(): bool
    {
        return $this->user()->can('view', $this->form);
    }

    public function rules(): array
    {
        $validColumns = collect(array_merge(
            $this->form->properties,
            $this->form->removed_properties ?? []
        ))->pluck('id')->toArray();
        $validColumns[] = 'created_at';
        $validColumns[] = 'status';
        $validColumns[] = 'ip_address';
        foreach (SubmissionAttribution::PARAMETERS as $parameter) {
            $validColumns[] = SubmissionAttribution::columnId($parameter);
        }

        return [
            'columns' => [
                'required',
                'array',
                function ($attribute, $value, $fail) use ($validColumns): void {
                    $submittedColumns = array_keys($value);
                    $invalidColumns = array_diff($submittedColumns, $validColumns);
                    if (! empty($invalidColumns)) {
                        $fail('The columns contain invalid values: '.implode(', ', $invalidColumns));
                    }
                },
            ],
            'format' => ['sometimes', 'string', Rule::in(['csv', 'xlsx'])],
            'columns.*' => ['boolean', 'required'],
            'submissionIds' => 'nullable|array',
            'submissionIds.*' => [
                'integer',
                Rule::exists('form_submissions', 'id')->where('form_id', $this->form->id),
            ],
        ];
    }
}
