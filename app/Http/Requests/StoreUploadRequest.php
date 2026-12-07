<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreUploadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Only .xlsx, .xls and .csv files up to 10 MB. CSV content is often detected as plain text, so "txt" is
     * accepted as a content type while the extension rule still requires one of the three spreadsheet extensions.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'max:10240', 'extensions:xlsx,xls,csv', 'mimes:xlsx,xls,csv,txt'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'file.extensions' => 'The file must be an Excel (.xlsx, .xls) or CSV (.csv) file.',
            'file.mimes' => 'The file must be an Excel (.xlsx, .xls) or CSV (.csv) file.',
            'file.max' => 'The file must not be larger than 10 MB.',
        ];
    }
}
