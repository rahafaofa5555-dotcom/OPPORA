<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UploadCvRequest extends FormRequest
{
    public const MAX_KB = 5120; // 5 MB

    public function authorize(): bool
    {
        return true; // the route already requires a signed-in student
    }

    /**
     * Only real PDF files up to 5 MB. "mimes" checks the extension and
     * "mimetypes" checks the file contents, so a renamed .exe is rejected.
     */
    public function rules(): array
    {
        return [
            'cv' => ['required', 'file', 'mimes:pdf', 'mimetypes:application/pdf', 'max:'.self::MAX_KB],
        ];
    }

    public function messages(): array
    {
        return [
            'cv.required' => 'Choose a PDF file to upload.',
            'cv.mimes' => 'Your CV must be a PDF file.',
            'cv.mimetypes' => 'Your CV must be a PDF file.',
            'cv.max' => 'Your CV must be 5 MB or smaller.',
            'cv.uploaded' => 'The file could not be uploaded. It may be larger than 5 MB.',
        ];
    }
}
