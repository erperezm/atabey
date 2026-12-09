<?php

namespace App\Http\Requests\Accounting;

use App\Models\Account;
use App\Rules\ExistsInProject;
use Brick\Math\BigDecimal;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * A manual entry typed by the admin (ATB-16.4): a date, a description and at least two lines, each
 * a debit or a credit on an active account. The entry must balance.
 */
class ManualEntryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // The route's `can:accounts.manage` middleware decides who may.
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('description'))) {
            $this->merge(['description' => trim($this->input('description'))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'entry_date' => ['required', 'date_format:Y-m-d'],
            'description' => ['required', 'string', 'max:255'],
            'lines' => ['required', 'array', 'min:2', 'max:50'],
            'lines.*.account_id' => ['required', 'integer', new ExistsInProject('accounts')],
            'lines.*.debit' => ['nullable', 'numeric', 'min:0', 'max:9999999999999.99', 'decimal:0,2'],
            'lines.*.credit' => ['nullable', 'numeric', 'min:0', 'max:9999999999999.99', 'decimal:0,2'],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $debits = BigDecimal::zero();
            $credits = BigDecimal::zero();
            foreach ($this->lines() as $index => $line) {
                $debit = BigDecimal::of($line['debit']);
                $credit = BigDecimal::of($line['credit']);
                // A line is a debit or a credit, never both and never empty.
                if ($debit->isPositive() === $credit->isPositive()) {
                    $validator->errors()->add("lines.{$index}.debit", __('accounts.line_one_side'));
                }
                $debits = $debits->plus($debit);
                $credits = $credits->plus($credit);
            }
            if (! $debits->isEqualTo($credits)) {
                $validator->errors()->add('lines', __('accounts.entry_unbalanced', ['debits' => (string) $debits->toScale(2), 'credits' => (string) $credits->toScale(2)]));
            }

            $accounts = Account::query()->whereIn('id', array_column($this->lines(), 'account_id'))->get()->keyBy('id');
            foreach ($this->lines() as $index => $line) {
                if ($accounts->get($line['account_id'])?->active !== true) {
                    $validator->errors()->add("lines.{$index}.account_id", __('accounts.mapping_inactive'));
                }
            }
        }];
    }

    /**
     * The lines with amounts filled in, so an empty side counts as zero.
     *
     * @return list<array{account_id: int, debit: string, credit: string}>
     */
    public function lines(): array
    {
        $lines = [];
        foreach ((array) $this->input('lines') as $line) {
            $line = (array) $line;
            $lines[] = [
                'account_id' => (int) ($line['account_id'] ?? 0),
                'debit' => is_numeric($line['debit'] ?? null) ? (string) $line['debit'] : '0',
                'credit' => is_numeric($line['credit'] ?? null) ? (string) $line['credit'] : '0',
            ];
        }

        return $lines;
    }
}
