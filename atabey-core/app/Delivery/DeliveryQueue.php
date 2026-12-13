<?php

namespace App\Delivery;

use App\Models\Delivery;
use App\Models\Sale;
use Illuminate\Support\Carbon;

/**
 * Puts invoices in the delivery queue (ATB-13.8): one entry for each channel the customer prefers
 * (ATB-4.2) that the app can send on and that the customer has a address for. The queue is a table;
 * {@see DeliveryRunner} sends what is queued, so invoicing never waits for a mail server.
 */
class DeliveryQueue
{
    /**
     * Queues the invoice for the customer's preferred channels. A walk-in customer, or one without
     * a preferred channel with data, gets nothing.
     *
     * @return list<Delivery> What was queued
     */
    public function enqueue(Sale $sale, ?int $userId): array
    {
        $customer = $sale->customer;
        if ($customer === null) {
            return [];
        }

        $queued = [];
        foreach ($customer->preferred_channels as $name) {
            $channel = DeliveryChannel::tryFrom($name);
            $recipient = $channel === null ? null : $this->recipient($channel, $customer->email, $customer->whatsapp, $customer->telegram);
            if ($channel === null || ! $channel->isAvailable() || $recipient === null || $recipient === '') {
                continue;
            }
            $queued[] = $this->add($sale, $channel, $recipient, $userId);
        }

        return $queued;
    }

    /** Queues one more delivery of the invoice on a channel, by hand (a resend). */
    public function add(Sale $sale, DeliveryChannel $channel, string $recipient, ?int $userId): Delivery
    {
        $delivery = new Delivery([
            'sale_id' => $sale->id, 'channel' => $channel, 'recipient' => $recipient,
            'status' => DeliveryStatus::Queued, 'attempts' => 0, 'next_attempt_at' => Carbon::now(),
        ]);
        $delivery->created_by = $userId;
        $delivery->save();

        return $delivery;
    }

    /** Puts a failed delivery back in the queue with its attempts cleared. */
    public function retry(Delivery $delivery): void
    {
        $delivery->forceFill([
            'status' => DeliveryStatus::Queued, 'attempts' => 0, 'next_attempt_at' => Carbon::now(), 'error' => null,
        ])->save();
    }

    private function recipient(DeliveryChannel $channel, ?string $email, ?string $whatsapp, ?string $telegram): ?string
    {
        return match ($channel) {
            DeliveryChannel::Email => $email,
            DeliveryChannel::Whatsapp => $whatsapp,
            DeliveryChannel::Telegram => $telegram,
        };
    }
}
