<?php

namespace App\Services;

use App\Models\Invoice;
use App\Support\AmountInWords;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdf;
use Illuminate\Support\Facades\Storage;

class InvoicePdf
{
    public function make(Invoice $invoice): DomPdf
    {
        $invoice->loadMissing(['items', 'placeOfSupply', 'company.state']);
        $company = $invoice->company;

        // dompdf reads images from disk, not over HTTP.
        $logo = $company->logo_path && Storage::disk('public')->exists($company->logo_path)
            ? 'data:image/'.pathinfo($company->logo_path, PATHINFO_EXTENSION).';base64,'.base64_encode(Storage::disk('public')->get($company->logo_path))
            : null;

        return Pdf::loadView('pdf.invoice', [
            'invoice' => $invoice,
            'company' => $company,
            'logo' => $logo,
            'amountInWords' => AmountInWords::rupees($invoice->total),
            'title' => $invoice->charges_tax ? 'TAX INVOICE' : 'BILL OF SUPPLY',
        ])->setPaper('a4');
    }

    public function filename(Invoice $invoice): string
    {
        return preg_replace('/[^A-Za-z0-9\-]+/', '-', $invoice->invoice_number).'.pdf';
    }
}
