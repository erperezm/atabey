<?php

namespace App\Delivery;

/**
 * The ways an invoice can reach a customer (ATB-4.2). Only email is sent so far: WhatsApp and
 * Telegram come later (ATB-13.9, ATB-13.11), and a customer who prefers them still gets an email
 * when they have one and prefer it too.
 */
enum DeliveryChannel: string
{
    case Email = 'email';
    case Whatsapp = 'whatsapp';
    case Telegram = 'telegram';

    /** Whether the app can send on this channel yet. */
    public function isAvailable(): bool
    {
        return $this === self::Email;
    }
}
