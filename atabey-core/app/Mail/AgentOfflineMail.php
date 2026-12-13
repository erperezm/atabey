<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** The email the admins get when a print agent has been offline too long (ATB-13.15). */
class AgentOfflineMail extends Mailable
{
    public function __construct(private readonly string $agent, private readonly string $project, private readonly int $minutes) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('printing.offline_subject', ['agent' => $this->agent]));
    }

    public function content(): Content
    {
        return new Content(view: 'mail.agent-offline', with: [
            'agent' => $this->agent, 'project' => $this->project, 'minutes' => $this->minutes,
        ]);
    }
}
