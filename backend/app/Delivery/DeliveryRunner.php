<?php

namespace App\Delivery;

use App\Mail\InvoiceMail;
use App\Models\Delivery;
use App\Models\Project;
use App\Models\Sale;
use App\Projects\CurrentProject;
use App\Projects\ProjectScope;
use App\Sales\InvoicePdf;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Sends what is in the delivery queue (ATB-13.8). The cron job runs it every minute. Each delivery
 * gets as many attempts as there are waits in `atabey.delivery.retry_minutes` plus the first; a
 * failure keeps its reason, shows on the invoice and can be retried by hand. The hosting's hourly
 * email limit is respected: what does not fit waits for the next hour.
 */
class DeliveryRunner
{
    /** The most deliveries one run takes, so a run never outlasts its minute. */
    private const BATCH = 50;

    public function __construct(private readonly InvoicePdf $pdf) {}

    /** @return int How many deliveries were sent */
    public function run(): int
    {
        $sentThisHour = Delivery::query()->withoutGlobalScope(ProjectScope::class)
            ->where('channel', DeliveryChannel::Email->value)->where('status', DeliveryStatus::Sent->value)
            ->where('sent_at', '>=', Carbon::now()->subHour())->count();
        $limit = (int) config('atabey.delivery.mail_hourly_limit');

        $due = Delivery::query()->withoutGlobalScope(ProjectScope::class)
            ->where('status', DeliveryStatus::Queued->value)->where('next_attempt_at', '<=', Carbon::now())
            ->orderBy('id')->limit(self::BATCH)->get();

        $sent = 0;
        foreach ($due as $delivery) {
            if ($delivery->channel === DeliveryChannel::Email && $sentThisHour + $sent >= $limit) {
                continue; // Over the hosting's limit: it stays queued.
            }
            if ($this->attempt($delivery)) {
                $sent++;
            }
        }

        return $sent;
    }

    /** One attempt, in the project of the delivery; true when it was sent. */
    private function attempt(Delivery $delivery): bool
    {
        $project = Project::query()->find($delivery->project_id);
        if ($project === null) {
            return false;
        }

        return app(CurrentProject::class)->runAs($project, function () use ($delivery): bool {
            $sale = Sale::query()->with(['project', 'customer', 'seller', 'lines.product', 'lines.packaging'])->find($delivery->sale_id);
            if ($sale === null) {
                $this->fail($delivery, 'The invoice no longer exists.', final: true);

                return false;
            }

            $previous = App::getLocale();
            try {
                // The email speaks the language of the person who sold.
                if ($sale->seller->language !== null) {
                    App::setLocale($sale->seller->language);
                }
                Mail::to($delivery->recipient)->send(new InvoiceMail($sale, $this->pdf->render($sale)));
            } catch (Throwable $e) {
                $this->fail($delivery, $e->getMessage());

                return false;
            } finally {
                App::setLocale($previous);
            }

            $delivery->forceFill([
                'status' => DeliveryStatus::Sent, 'attempts' => $delivery->attempts + 1,
                'sent_at' => Carbon::now(), 'next_attempt_at' => null, 'error' => null,
            ])->save();

            return true;
        });
    }

    /** Notes a failed attempt: another one is scheduled, or the delivery is given up. */
    private function fail(Delivery $delivery, string $reason, bool $final = false): void
    {
        $attempts = $delivery->attempts + 1;
        /** @var list<int> $waits */
        $waits = config('atabey.delivery.retry_minutes');
        $giveUp = $final || $attempts > count($waits);

        $delivery->forceFill([
            'status' => $giveUp ? DeliveryStatus::Failed : DeliveryStatus::Queued,
            'attempts' => $attempts,
            'next_attempt_at' => $giveUp ? null : Carbon::now()->addMinutes($waits[$attempts - 1]),
            'error' => mb_substr($reason, 0, 500),
        ])->save();
    }
}
