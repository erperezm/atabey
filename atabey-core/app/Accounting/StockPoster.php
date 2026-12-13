<?php

namespace App\Accounting;

use App\Models\Shrinkage;
use App\Models\StockCount;
use Brick\Math\BigDecimal;

/**
 * The entries of goods that are lost or found (ATB-16.3): a write-off takes the cost of the goods
 * out of inventory into shrinkage, and a count adjusts inventory by the net difference it found,
 * missing goods as a loss and extra goods as a gain on the same account. Moving goods between
 * warehouses changes nothing in the books: it is still the same inventory.
 */
final class StockPoster
{
    public const SHRINKAGE = 'shrinkage';

    public const COUNT = 'stock_count';

    public function __construct(private readonly Journal $journal) {}

    public function postShrinkage(Shrinkage $shrinkage, ?int $userId): void
    {
        $this->journal->post(self::SHRINKAGE, $shrinkage->id, $shrinkage->created_at ?? now(), __('accounting.shrinkage', ['id' => $shrinkage->id]), [
            PostingLine::debit(AccountRole::Shrinkage, $shrinkage->total_cost),
            PostingLine::credit(AccountRole::Inventory, $shrinkage->total_cost),
        ], $userId);
    }

    public function voidShrinkage(Shrinkage $shrinkage, ?int $userId): void
    {
        $this->journal->reverse(self::SHRINKAGE, $shrinkage->id, $userId);
    }

    /** Posts the net difference of a count; a count that found nothing posts nothing. */
    public function postCount(StockCount $count, ?int $userId): void
    {
        $count->load('lines');
        $net = BigDecimal::zero();
        foreach ($count->lines as $line) {
            $net = $net->plus($line->difference_cost);
        }
        $loss = $net->isNegative();

        $this->journal->post(self::COUNT, $count->id, $count->created_at ?? now(), __('accounting.count', ['id' => $count->id]), [
            $loss ? PostingLine::debit(AccountRole::Shrinkage, $net->abs()) : PostingLine::credit(AccountRole::Shrinkage, $net->abs()),
            $loss ? PostingLine::credit(AccountRole::Inventory, $net->abs()) : PostingLine::debit(AccountRole::Inventory, $net->abs()),
        ], $userId);
    }
}
