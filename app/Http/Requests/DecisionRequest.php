<?php

namespace App\Http\Requests;

use App\Enums\ApplicationStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DecisionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('decide', $this->route('application'));
    }

    public function rules(): array
    {
        return [
            'decision' => ['required', Rule::in(['approved', 'rejected', 'info_requested'])],
            'reason' => ['required', 'string', 'min:10', 'max:2000'],
        ];
    }

    public function decision(): ApplicationStatus
    {
        return ApplicationStatus::from($this->validated('decision'));
    }
}
