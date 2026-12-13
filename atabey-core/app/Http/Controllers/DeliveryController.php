<?php

namespace App\Http\Controllers;

use App\Delivery\DeliveryChannel;
use App\Delivery\DeliveryQueue;
use App\Delivery\DeliveryStatus;
use App\Models\Delivery;
use App\Models\Project;
use App\Models\Sale;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The deliveries of an invoice (ATB-13.8): what was sent, to whom, when and with what result, and
 * the two things done by hand: send it again, and retry one that failed. The sending itself is
 * done from the queue by the cron job.
 */
class DeliveryController extends Controller
{
    public function __construct(private readonly DeliveryQueue $queue) {}

    public function index(Project $project, Sale $sale): JsonResponse
    {
        return response()->json(Delivery::query()->where('sale_id', $sale->id)->orderByDesc('id')->get()
            ->map(fn (Delivery $d): array => $this->present($d))->values());
    }

    /** Sends the invoice again: to the customer's preferred channels, or to one address when it is given. */
    public function store(Request $request, Project $project, Sale $sale): JsonResponse
    {
        $data = $request->validate([
            'channel' => ['nullable', Rule::enum(DeliveryChannel::class)],
            'recipient' => ['nullable', 'string', 'max:160', 'required_with:channel'],
        ]);

        $userId = $request->user()?->id;
        if (isset($data['channel'])) {
            $channel = DeliveryChannel::from($data['channel']);
            abort_unless($channel->isAvailable(), 422, __('deliveries.channel_unavailable'));
            if ($channel === DeliveryChannel::Email) {
                $request->validate(['recipient' => ['email']]);
            }
            $queued = [$this->queue->add($sale, $channel, $data['recipient'], $userId)];
        } else {
            $queued = $this->queue->enqueue($sale->load('customer'), $userId);
            abort_if($queued === [], 422, __('deliveries.nowhere_to_send'));
        }

        return response()->json(array_map(fn (Delivery $d): array => $this->present($d), $queued), 201);
    }

    /** Puts a failed delivery back in the queue. */
    public function retry(Project $project, Sale $sale, Delivery $delivery): JsonResponse
    {
        abort_unless($delivery->sale_id === $sale->id, 404);
        abort_unless($delivery->status === DeliveryStatus::Failed, 409, __('deliveries.not_failed'));

        $this->queue->retry($delivery);

        return response()->json($this->present($delivery->refresh()));
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Delivery $delivery): array
    {
        return [
            'id' => $delivery->id,
            'channel' => $delivery->channel->value,
            'recipient' => $delivery->recipient,
            'status' => $delivery->status->value,
            'attempts' => $delivery->attempts,
            'error' => $delivery->error,
            'sent_at' => $delivery->sent_at?->toIso8601String(),
            'created_at' => $delivery->created_at?->toIso8601String(),
        ];
    }
}
