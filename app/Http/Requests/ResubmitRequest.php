<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ResubmitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('resubmit', $this->route('application'));
    }

    public function rules(): array
    {
        return [
            // The applicant must answer the inspector; a blank resubmit would just bounce back.
            'note' => ['required', 'string', 'min:10', 'max:2000'],
        ];
    }
}
