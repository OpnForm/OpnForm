<?php

namespace App\Http\Requests;

use App\Models\Forms\Form;

class UpdateFormRequest extends UserFormRequest
{
    public function authorize(): bool
    {
        return $this->form instanceof Form
            && $this->user() !== null
            && $this->user()->can('update', $this->form);
    }
}
