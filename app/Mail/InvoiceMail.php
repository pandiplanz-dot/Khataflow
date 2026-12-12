<?php

namespace App\Mail;

use App\Models\Contact;
use App\Models\Invoice;
use App\Services\DocumentPdf;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class InvoiceMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Invoice $invoice, public string $mailSubject, public string $body) {}

    public function envelope(): Envelope
    {
        $company = $this->invoice->company;

        return new Envelope(
            subject: $this->mailSubject,
            replyTo: $company->email ? [new Address($company->email, $company->name)] : [],
        );
    }

    public function content(): Content
    {
        return new Content(view: 'mail.invoice', with: [
            'body' => $this->body,
            'company' => $this->invoice->company,
            // Customers with the portal turned on get a link to all their invoices.
            'portalUrl' => Contact::withoutGlobalScope('company')->find($this->invoice->contact_id)?->portalUrl(),
        ]);
    }

    public function attachments(): array
    {
        return [
            Attachment::fromData(fn () => app(DocumentPdf::class)->invoice($this->invoice)->output(), DocumentPdf::filename($this->invoice->invoice_number))
                ->withMime('application/pdf'),
        ];
    }
}
