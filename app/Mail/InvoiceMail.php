<?php

namespace App\Mail;

use App\Models\Invoice;
use App\Services\InvoicePdf;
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
        return new Content(view: 'mail.invoice', with: ['body' => $this->body, 'company' => $this->invoice->company]);
    }

    public function attachments(): array
    {
        $pdf = app(InvoicePdf::class);

        return [
            Attachment::fromData(fn () => $pdf->make($this->invoice)->output(), $pdf->filename($this->invoice))->withMime('application/pdf'),
        ];
    }
}
