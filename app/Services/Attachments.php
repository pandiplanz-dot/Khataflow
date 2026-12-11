<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Receipts and bill copies. Stored on the private disk (never under public/), in a folder per
 * company, and served only through controllers that have already checked permission.
 */
class Attachments
{
    /** @return array{path: string, name: string} */
    public function store(UploadedFile $file, int $companyId, string $folder): array
    {
        return [
            'path' => $file->store("companies/{$companyId}/{$folder}", 'local'),
            'name' => mb_substr($file->getClientOriginalName(), 0, 255),
        ];
    }

    public function delete(?string $path): void
    {
        if ($path) {
            Storage::disk('local')->delete($path);
        }
    }

    /** Show the file inline (images and PDFs open in the browser tab). */
    public function response(string $path, string $name): StreamedResponse
    {
        abort_unless(Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, $name, [
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'",
        ]);
    }

    /** Validation rules for an optional attachment upload. */
    public static function rules(): array
    {
        return ['nullable', 'file', 'mimes:'.implode(',', config('khataflow.attachment_mimes')), 'max:'.config('khataflow.attachment_max_kb')];
    }
}
