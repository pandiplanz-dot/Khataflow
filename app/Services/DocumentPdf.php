<?php

namespace App\Services;

use App\Models\Company;
use App\Models\CreditNote;
use App\Models\Estimate;
use App\Models\Invoice;
use App\Support\AmountInWords;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdf;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/**
 * PDFs of customer documents. Invoices, estimates and credit notes share one template
 * (resources/views/pdf/document.blade.php); each passes its own title, dates and deductions.
 */
class DocumentPdf
{
    public function invoice(Invoice $invoice): DomPdf
    {
        $invoice->loadMissing(['items', 'placeOfSupply', 'company.state']);

        return $this->render($invoice, $invoice->invoice_number, [
            'title' => $invoice->charges_tax ? 'TAX INVOICE' : 'BILL OF SUPPLY',
            'dates' => ['Invoice date' => $invoice->invoice_date, 'Due date' => $invoice->due_date],
            'stamp' => $invoice->status === Invoice::VOID ? 'VOID' : null,
            'deductions' => array_filter([
                'Payments received' => (float) $invoice->amount_paid ? $invoice->amount_paid : null,
                'Credit notes' => (float) $invoice->credits_applied ? $invoice->credits_applied : null,
            ]),
            'showBank' => true,
        ]);
    }

    public function estimate(Estimate $estimate): DomPdf
    {
        $estimate->loadMissing(['items', 'placeOfSupply', 'company.state']);

        return $this->render($estimate, $estimate->estimate_number, [
            'title' => 'ESTIMATE',
            'subtitles' => array_filter([$estimate->reference ? "Reference: {$estimate->reference}" : null]),
            'dates' => ['Estimate date' => $estimate->estimate_date, 'Valid until' => $estimate->expiry_date],
        ]);
    }

    public function creditNote(CreditNote $note): DomPdf
    {
        $note->loadMissing(['items', 'placeOfSupply', 'company.state', 'invoice']);

        return $this->render($note, $note->credit_note_number, [
            'title' => 'CREDIT NOTE',
            'subtitles' => [
                "Against invoice {$note->invoice->invoice_number} dated {$note->invoice->invoice_date->format('d M Y')}",
                'Reason: '.(config('khataflow.credit_note_reasons')[$note->reason] ?? $note->reason),
            ],
            'dates' => ['Credit note date' => $note->credit_note_date],
        ]);
    }

    public static function filename(string $number): string
    {
        return preg_replace('/[^A-Za-z0-9\-]+/', '-', $number).'.pdf';
    }

    private function render(Model $doc, string $number, array $options): DomPdf
    {
        /** @var Company $company */
        $company = $doc->company;

        return Pdf::loadView('pdf.document', $options + [
            'doc' => $doc,
            'number' => $number,
            'company' => $company,
            'logo' => $this->logo($company),
            'amountInWords' => AmountInWords::rupees($doc->total),
            'subtitles' => [],
            'stamp' => null,
            'deductions' => [],
            'showBank' => false,
        ])->setPaper('a4');
    }

    /** dompdf reads images from disk, not over HTTP, so the logo is inlined. */
    private function logo(Company $company): ?string
    {
        if (! $company->logo_path || ! Storage::disk('public')->exists($company->logo_path)) {
            return null;
        }

        return 'data:image/'.pathinfo($company->logo_path, PATHINFO_EXTENSION).';base64,'
            .base64_encode(Storage::disk('public')->get($company->logo_path));
    }
}
