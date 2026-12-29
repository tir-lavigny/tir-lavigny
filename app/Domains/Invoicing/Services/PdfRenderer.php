<?php

namespace App\Domains\Invoicing\Services;

use Illuminate\Support\Facades\File;
use Spatie\LaravelPdf\Facades\Pdf;

class PdfRenderer
{
    /**
     * The storage directory is a volume on the servers: the font cache directory of a new release is missing there.
     *
     * @param  array<string, mixed>  $data
     */
    public function render(string $view, array $data): string
    {
        File::ensureDirectoryExists(config('laravel-pdf.dompdf.font_dir'));

        return Pdf::view($view, $data)
            ->driver('dompdf')
            ->format('a4')
            ->generatePdfContent();
    }
}
