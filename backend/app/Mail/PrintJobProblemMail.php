<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** The email a seller gets when an invoice could not be printed: nobody took it in time, or it failed every time (ATB-13.17). */
class PrintJobProblemMail extends Mailable
{
    public function __construct(
        private readonly string $reason,
        private readonly string $reference,
        private readonly string $agent,
        private readonly ?string $error,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('printing.problem_subject', ['reference' => $this->reference]));
    }

    public function content(): Content
    {
        return new Content(view: 'mail.print-job-problem', with: [
            'body' => __('printing.problem_'.$this->reason, ['reference' => $this->reference, 'agent' => $this->agent]),
            'error' => $this->error,
        ]);
    }
}
