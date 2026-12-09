<?php

namespace App\Pricing;

use App\Audit\Activity;
use App\Models\Product;
use App\Models\User;

/**
 * The changes of the sale price of a product, with when and by whom (ATB-6.4). It is read from the
 * audit log, which already keeps every change of the product with its old and new values, so
 * there is no second copy to keep in step. The first entry is the price it was created with.
 */
final class PriceHistory
{
    /** The most changes returned; a price changed so often is not worth paging. */
    private const LIMIT = 200;

    /**
     * Newest change first.
     *
     * @return list<array{id: int, date: string|null, user: array{id: int, name: string}|null, event: string, old_price: string|null, new_price: string|null}>
     */
    public function for(Product $product): array
    {
        $entries = Activity::query()->with('causer')
            ->where('subject_type', $product->getMorphClass())->where('subject_id', $product->id)
            ->whereIn('event', ['created', 'updated'])->orderByDesc('id')->get();

        $history = [];
        foreach ($entries as $entry) {
            $changes = $entry->attribute_changes;
            $new = $changes?->get('attributes') ?? [];
            if (! is_array($new) || ! array_key_exists('sale_price', $new)) {
                continue;
            }
            $old = $changes?->get('old') ?? [];
            $causer = $entry->causer instanceof User ? $entry->causer : null;
            $history[] = [
                'id' => $entry->id,
                'date' => $entry->created_at?->toIso8601String(),
                'user' => $causer === null ? null : ['id' => $causer->id, 'name' => $causer->name],
                'event' => (string) $entry->event,
                'old_price' => is_array($old) && isset($old['sale_price']) ? $this->price($old['sale_price']) : null,
                'new_price' => $new['sale_price'] === null ? null : $this->price($new['sale_price']),
            ];
            if (count($history) >= self::LIMIT) {
                break;
            }
        }

        return $history;
    }

    /** Prices are kept with four decimals; people read them with two. */
    private function price(mixed $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }
}
