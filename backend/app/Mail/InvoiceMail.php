<?php

namespace App\Mail;

use App\Models\Sale;
use App\Numbering\DocumentType;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** The email a customer gets with the PDF of their invoice (ATB-13.8). */
class InvoiceMail extends Mailable
{
    public function __construct(private readonly Sale $sale, private readonly string $pdf) {}

    private function reference(): string
    {
        return DocumentType::Invoice->reference((int) $this->sale->number);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('invoice.mail_subject', ['reference' => $this->reference(), 'issuer' => $this->sale->project->name]));
    }

    public function content(): Content
    {
        return new Content(view: 'mail.invoice', with: [
            'reference' => $this->reference(),
            'issuer' => $this->sale->project->name,
            'customer' => $this->sale->customer?->name,
            'total' => number_format((float) $this->sale->total, 2, '.', ','),
        ]);
    }

    /**
     * @return list<Attachment>
     */
    public function attachments(): array
    {
        return [Attachment::fromData(fn (): string => $this->pdf, $this->reference().'.pdf')->withMime('application/pdf')];
    }
}
