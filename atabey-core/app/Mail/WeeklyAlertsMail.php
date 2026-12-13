<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** The weekly email with the red alerts of the dashboard (ATB-14.8). */
class WeeklyAlertsMail extends Mailable
{
    /**
     * @param  list<array{key: string, value: string, format: string}>  $alerts
     */
    public function __construct(private readonly string $project, private readonly string $until, private readonly array $alerts, private readonly string $link) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('stats.weekly_subject', ['project' => $this->project]));
    }

    public function content(): Content
    {
        return new Content(view: 'mail.weekly-alerts', with: ['project' => $this->project, 'until' => $this->until, 'alerts' => $this->alerts, 'link' => $this->link]);
    }
}
