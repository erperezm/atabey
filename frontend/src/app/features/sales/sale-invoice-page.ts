import { DOCUMENT } from '@angular/common';
import {
  ChangeDetectionStrategy,
  Component,
  DestroyRef,
  OnInit,
  effect,
  inject,
  signal,
} from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { ActivatedRoute, RouterLink } from '@angular/router';
import { TranslocoPipe } from '@jsverse/transloco';

import { CanDirective } from '../../core/projects/can.directive';
import { InvoicePrinter } from '../printing/invoice-printer';
import { InvoiceDeliveries } from './invoice-deliveries';
import { environment } from '../../../environments/environment';
import { SaleDetail, SalesApi } from './sales-api';

/** The two paper sizes of an invoice: the 80 mm thermal ticket and the full letter page. */
export type InvoiceFormat = 'ticket' | 'letter';

/**
 * A processed invoice laid out for paper (ATB-13.7): project data, customer, lines, ITBIS and
 * totals. The browser prints it, so a thermal printer set to 80 mm gets the ticket and any other
 * printer the letter page. The buttons are left out of the printed page.
 */
@Component({
  selector: 'app-sale-invoice-page',
  imports: [RouterLink, TranslocoPipe, InvoiceDeliveries, InvoicePrinter, CanDirective],
  templateUrl: './sale-invoice-page.html',
  styleUrl: './sale-invoice-page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class SaleInvoicePage implements OnInit {
  private readonly api = inject(SalesApi);
  private readonly destroyRef = inject(DestroyRef);
  private readonly document = inject(DOCUMENT);
  private readonly route = inject(ActivatedRoute).snapshot;
  protected readonly projectId = Number(this.route.paramMap.get('id'));
  protected readonly saleId = Number(this.route.paramMap.get('saleId'));

  /** The full-page PDF the server makes, the one sent to customers. */
  protected readonly pdfUrl = `${environment.apiBaseUrl}/projects/${this.projectId}/sales/${this.saleId}/pdf`;
  protected readonly sale = signal<SaleDetail | null>(null);
  protected readonly failed = signal(false);
  protected readonly format = signal<InvoiceFormat>(
    this.route.queryParamMap.get('format') === 'letter' ? 'letter' : 'ticket',
  );
  protected readonly newSaleLink = ['/projects', this.projectId, 'sales', 'new'];

  constructor() {
    // The paper size of the print dialog follows the chosen format.
    const style = this.document.createElement('style');
    this.document.head.appendChild(style);
    effect(() => {
      style.textContent =
        this.format() === 'ticket'
          ? '@media print { @page { size: 80mm auto; margin: 2mm; } }'
          : '@media print { @page { size: letter; margin: 15mm; } }';
    });
    this.destroyRef.onDestroy(() => style.remove());
  }

  ngOnInit(): void {
    this.api
      .get(this.projectId, this.saleId)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({ next: (sale) => this.sale.set(sale), error: () => this.failed.set(true) });
  }

  protected print(): void {
    window.print();
  }
}
