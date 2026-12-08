import { HttpErrorResponse } from '@angular/common/http';
import {
  ChangeDetectionStrategy,
  Component,
  DestroyRef,
  OnInit,
  computed,
  inject,
  signal,
} from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { TranslocoPipe, TranslocoService } from '@jsverse/transloco';
import { InputTextModule } from 'primeng/inputtext';

import { Notifier } from '../../core/notifications/notifier';
import { Customer, CustomersApi } from '../parties/customers-api';
import { PAYMENT_METHODS, CustomerPaymentsApi } from './customer-payments-api';
import { Receivable, ReceivablesApi } from './receivables-api';

/**
 * Records a collection from a customer and applies it to one or more of its open credit
 * invoices (ATB-11.2). The person types how much of each invoice is paid; the server refuses
 * anything above a balance.
 */
@Component({
  selector: 'app-customer-payment-form-page',
  imports: [ReactiveFormsModule, RouterLink, TranslocoPipe, InputTextModule],
  templateUrl: './customer-payment-form-page.html',
  styleUrl: './customer-payment-form-page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class CustomerPaymentFormPage implements OnInit {
  private readonly api = inject(CustomerPaymentsApi);
  private readonly receivablesApi = inject(ReceivablesApi);
  private readonly customersApi = inject(CustomersApi);
  private readonly router = inject(Router);
  private readonly notifier = inject(Notifier);
  private readonly transloco = inject(TranslocoService);
  private readonly destroyRef = inject(DestroyRef);
  protected readonly projectId = Number(inject(ActivatedRoute).snapshot.paramMap.get('id'));

  protected readonly methods = PAYMENT_METHODS;
  protected readonly customers = signal<Customer[]>([]);
  protected readonly invoices = signal<Receivable[]>([]);
  /** What is typed for each invoice (by id). */
  protected readonly amounts = signal<Record<number, string>>({});
  protected readonly busy = signal(false);
  protected readonly error = signal<string | null>(null);
  protected readonly listLink = ['/projects', this.projectId, 'customer-payments'];

  protected readonly form = inject(FormBuilder).nonNullable.group({
    customer_id: [null as number | null, Validators.required],
    paid_on: [new Date().toISOString().slice(0, 10), Validators.required],
    method: ['cash' as (typeof PAYMENT_METHODS)[number]],
    reference: [''],
    note: [''],
  });

  /** What will be applied, to show before saving. */
  protected readonly total = computed(() =>
    this.invoices()
      .reduce((sum, invoice) => sum + Math.max(0, Number(this.amounts()[invoice.id] ?? 0)), 0)
      .toFixed(2),
  );

  ngOnInit(): void {
    this.customersApi
      .list(this.projectId, { status: 'active' })
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe((customers) => this.customers.set(customers.data));
  }

  /** Loads what the chosen customer owes, the oldest due first. */
  protected customerChanged(): void {
    const customerId = this.form.controls.customer_id.value;
    this.invoices.set([]);
    this.amounts.set({});
    if (customerId === null) {
      return;
    }
    this.receivablesApi
      .list(this.projectId, { customer_id: customerId, status: 'open', per_page: 100 })
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe((page) => this.invoices.set(page.data));
  }

  protected setAmount(invoice: Receivable, value: string): void {
    this.amounts.update((all) => ({ ...all, [invoice.id]: value }));
  }

  protected payInFull(invoice: Receivable): void {
    this.setAmount(invoice, invoice.balance);
  }

  protected save(): void {
    const { customer_id, paid_on, method, reference, note } = this.form.getRawValue();
    const allocations = this.invoices()
      .map((invoice) => ({
        sale_id: invoice.id,
        amount: (this.amounts()[invoice.id] ?? '').trim(),
      }))
      .filter((a) => Number(a.amount) > 0);
    if (customer_id === null || this.form.invalid || allocations.length === 0) {
      this.error.set(this.transloco.translate('customerPayments.nothingToPay'));
      return;
    }

    this.busy.set(true);
    this.error.set(null);
    this.api
      .create(this.projectId, {
        customer_id,
        paid_on,
        method,
        reference: reference.trim() || null,
        note: note.trim() || null,
        allocations,
      })
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: (payment) => {
          this.notifier.success(
            this.transloco.translate('customerPayments.saved', { number: payment.number }),
          );
          void this.router.navigate([...this.listLink, payment.id, 'receipt']);
        },
        error: (err: HttpErrorResponse) => {
          this.busy.set(false);
          const body = err.error as { message?: string; errors?: Record<string, string[]> } | null;
          const first = Object.values(body?.errors ?? {})[0]?.[0];
          this.error.set(
            (err.status === 422 ? first : undefined) ??
              (err.status === 409 ? body?.message : undefined) ??
              this.transloco.translate('customerPayments.error'),
          );
        },
      });
  }
}
