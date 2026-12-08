import {
  ChangeDetectionStrategy,
  Component,
  DestroyRef,
  OnInit,
  inject,
  signal,
} from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { ActivatedRoute, RouterLink } from '@angular/router';
import { TranslocoPipe } from '@jsverse/transloco';

import { CustomerPayment, CustomerPaymentsApi } from './customer-payments-api';

/**
 * The receipt of a collection (ATB-11.2): what was received, from whom, how and which invoices
 * it paid. The browser prints it; the buttons are left out of the printed page.
 */
@Component({
  selector: 'app-customer-payment-receipt-page',
  imports: [RouterLink, TranslocoPipe],
  templateUrl: './customer-payment-receipt-page.html',
  styleUrl: './customer-payment-receipt-page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class CustomerPaymentReceiptPage implements OnInit {
  private readonly api = inject(CustomerPaymentsApi);
  private readonly destroyRef = inject(DestroyRef);
  private readonly params = inject(ActivatedRoute).snapshot.paramMap;
  protected readonly projectId = Number(this.params.get('id'));
  private readonly paymentId = Number(this.params.get('paymentId'));

  protected readonly payment = signal<CustomerPayment | null>(null);
  protected readonly failed = signal(false);
  protected readonly listLink = ['/projects', this.projectId, 'customer-payments'];

  ngOnInit(): void {
    this.api
      .get(this.projectId, this.paymentId)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({ next: (p) => this.payment.set(p), error: () => this.failed.set(true) });
  }

  protected print(): void {
    window.print();
  }
}
