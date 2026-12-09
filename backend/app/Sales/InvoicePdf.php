<?php

namespace App\Sales;

use App\Models\Sale;
use App\Models\SaleLine;
use App\Numbering\DocumentType;
use App\Printing\PrintFormat;
use Dompdf\Dompdf;
use Dompdf\Options;

/**
 * Makes the full-page, full-color PDF of a processed invoice (ATB-13.7) that is sent to customers
 * by email, WhatsApp or Telegram. The 80 mm ticket is printed by the browser instead. The data is
 * the same the printed screen shows: who sells, who buys, the lines, ITBIS and totals.
 */
class InvoicePdf
{
    /** The bytes of the PDF of a sale, in the language the app is using, on letter paper or as an 80 mm ticket. */
    public function render(Sale $sale, PrintFormat $format = PrintFormat::Letter, bool $copy = false): string
    {
        $html = $this->html($sale, $format, $copy);

        $options = new Options;
        // Nothing is fetched from outside and fonts are cached where the app may write.
        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');
        $cache = storage_path('app/dompdf');
        if (! is_dir($cache)) {
            mkdir($cache, 0775, true);
        }
        $options->set('fontDir', $cache);
        $options->set('fontCache', $cache);
        $options->set('tempDir', $cache);

        $pdf = new Dompdf($options);
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->setPaper($format === PrintFormat::Ticket ? $this->ticketPaper($sale) : 'letter');
        $pdf->render();

        return (string) $pdf->output();
    }

    /** The page the PDF is made from. */
    public function html(Sale $sale, PrintFormat $format = PrintFormat::Letter, bool $copy = false): string
    {
        $sale->loadMissing(['project', 'customer', 'lines.product', 'lines.packaging']);

        return view($format === PrintFormat::Ticket ? 'invoices.ticket' : 'invoices.letter', $this->data($sale) + ['copy' => $copy])->render();
    }

    /**
     * The 80 mm roll: 226.77 points wide, as tall as the lines need so no page is wasted.
     *
     * @return array{0: float, 1: float, 2: float, 3: float}
     */
    private function ticketPaper(Sale $sale): array
    {
        $height = 260 + 46 * $sale->lines->count();

        return [0.0, 0.0, 226.77, (float) $height];
    }

    /**
     * @return array<string, mixed>
     */
    private function data(Sale $sale): array
    {
        return [
            'reference' => DocumentType::Invoice->reference((int) $sale->number),
            'issuer' => ['name' => $sale->project->name, 'tax_id' => $sale->project->tax_id, 'address' => $sale->project->address],
            'voided' => $sale->voidSummary(),
            'date' => $sale->sold_on->toDateString(),
            'dueDate' => $sale->due_date?->toDateString(),
            'customer' => $sale->customer?->name,
            'customerDocument' => $sale->customer?->document_number,
            'note' => $sale->note,
            'lines' => $sale->lines->map(fn (SaleLine $line): array => [
                'code' => $line->product->code,
                'name' => $line->product->name,
                'packaging' => $line->packaging?->name,
                'quantity' => $this->quantity($line->quantity),
                'unit_price' => $this->money($line->unit_price),
                'discount' => $this->money($line->discount_amount),
                'itbis' => $this->money($line->itbis_amount),
                'total' => $this->money($line->total),
            ])->values()->all(),
            'totals' => [
                'subtotal' => $this->money($sale->subtotal),
                'discount' => $this->money($sale->discount_total),
                'itbis' => $this->money($sale->itbis_total),
                'total' => $this->money($sale->total),
            ],
        ];
    }

    /** A money amount with thousands separators, for reading. */
    private function money(string $amount): string
    {
        return number_format((float) $amount, 2, '.', ',');
    }

    /** A quantity without its trailing zeros. */
    private function quantity(string $quantity): string
    {
        return rtrim(rtrim(number_format((float) $quantity, 3, '.', ','), '0'), '.');
    }
}
