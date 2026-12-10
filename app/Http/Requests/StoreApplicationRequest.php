<?php

namespace App\Http\Requests;

use App\Models\Application;
use Illuminate\Foundation\Http\FormRequest;

class StoreApplicationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Application::class);
    }

    public function rules(): array
    {
        // "mimetypes" checks the real file content, not the file extension.
        $document = ['file', 'max:10240', 'mimetypes:application/pdf,image/png,image/jpeg'];

        return [
            'full_name' => ['required', 'string', 'max:120'],
            'date_of_birth' => ['required', 'date', 'before:today'],
            'nationality' => ['required', 'string', 'max:60'],
            'national_id' => ['required', 'string', 'max:30'],
            'declared_total_hours' => ['required', 'numeric', 'min:0', 'max:20000'],
            'declared_pic_hours' => ['required', 'numeric', 'min:0', 'max:20000'],
            'declared_solo_hours' => ['required', 'numeric', 'min:0', 'max:20000'],
            'declared_cross_country_hours' => ['required', 'numeric', 'min:0', 'max:20000'],
            'medical_class' => ['required', 'integer', 'in:1,2,3'],
            'medical_certificate' => ['required', ...$document],
            'logbook' => ['required', ...$document],
            'identity_document' => ['nullable', ...$document],
        ];
    }

    /** The typed-in fields, separated from the uploaded files. */
    public function declared(): array
    {
        return $this->safe()->except(['medical_certificate', 'logbook', 'identity_document']);
    }

    public function documents(): array
    {
        return array_filter([
            'medical_certificate' => $this->file('medical_certificate'),
            'logbook' => $this->file('logbook'),
            'identity_document' => $this->file('identity_document'),
        ]);
    }
}
