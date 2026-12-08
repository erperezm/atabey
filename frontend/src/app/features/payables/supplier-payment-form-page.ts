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
import { Supplier, SuppliersApi } from '../parties/suppliers-api';
import { Payable, PayablesApi } from './payables-api';
import { PAYMENT_METHODS, SupplierPaymentsApi } from './supplier-payments-api';

/**
 * Records a payment to a supplier and applies it to one or more of its open debts (ATB-10.2).
 * The person types how much of each debt is paid, in the currency of the debt; the server works
 * out the conversion and the exchange difference, and refuses anything above a balance.
 */
@Component({
  selector: 'app-supplier-payment-form-page',
  imports: [ReactiveFormsModule, RouterLink, TranslocoPipe, InputTextModule],
  templateUrl: './supplier-payment-form-page.html',
  styleUrl: './supplier-payment-form-page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class SupplierPaymentFormPage implements OnInit {
  private readonly api = inject(SupplierPaymentsApi);
  private readonly payablesApi = inject(PayablesApi);
  private readonly suppliersApi = inject(SuppliersApi);
  private readonly router = inject(Router);
  private readonly notifier = inject(Notifier);
  private readonly transloco = inject(TranslocoService);
  private readonly destroyRef = inject(DestroyRef);
  protected readonly projectId = Number(inject(ActivatedRoute).snapshot.paramMap.get('id'));

  protected readonly methods = PAYMENT_METHODS;
  protected readonly suppliers = signal<Supplier[]>([]);
  protected readonly debts = signal<Payable[]>([]);
  /** What is typed for each debt (by id), in the currency of the debt. */
  protected readonly amounts = signal<Record<number, string>>({});
  protected readonly busy = signal(false);
  protected readonly error = signal<string | null>(null);
  protected readonly listLink = ['/projects', this.projectId, 'supplier-payments'];

  protected readonly form = inject(FormBuilder).nonNullable.group({
    supplier_id: [null as number | null, Validators.required],
    paid_on: [new Date().toISOString().slice(0, 10), Validators.required],
    method: ['transfer' as (typeof PAYMENT_METHODS)[number]],
    currency: ['DOP' as 'DOP' | 'USD'],
    reference: [''],
    note: [''],
  });

  /** What will be applied, per currency of debt, to show before saving. */
  protected readonly totals = computed(() => {
    const sums: Record<string, number> = {};
    for (const debt of this.debts()) {
      const value = Number(this.amounts()[debt.id] ?? 0);
      if (value > 0) {
        sums[debt.currency] = (sums[debt.currency] ?? 0) + value;
      }
    }
    return Object.entries(sums).map(([currency, amount]) => ({
      currency,
      amount: amount.toFixed(2),
    }));
  });

  ngOnInit(): void {
    this.suppliersApi
      .list(this.projectId, { status: 'active', per_page: 100 })
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe((suppliers) => this.suppliers.set(suppliers.data));
  }

  /** Loads what the chosen supplier is owed, the oldest due first. */
  protected supplierChanged(): void {
    const supplierId = this.form.controls.supplier_id.value;
    this.debts.set([]);
    this.amounts.set({});
    if (supplierId === null) {
      return;
    }
    this.payablesApi
      .list(this.projectId, { supplier_id: supplierId, status: 'open', per_page: 100 })
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe((page) => this.debts.set(page.data));
  }

  protected setAmount(debt: Payable, value: string): void {
    this.amounts.update((all) => ({ ...all, [debt.id]: value }));
  }

  protected payInFull(debt: Payable): void {
    this.setAmount(debt, debt.balance);
  }

  protected save(): void {
    const { supplier_id, paid_on, method, currency, reference, note } = this.form.getRawValue();
    const allocations = this.debts()
      .map((debt) => ({ payable_id: debt.id, amount: (this.amounts()[debt.id] ?? '').trim() }))
      .filter((a) => Number(a.amount) > 0);
    if (supplier_id === null || this.form.invalid || allocations.length === 0) {
      this.error.set(this.transloco.translate('supplierPayments.nothingToPay'));
      return;
    }

    this.busy.set(true);
    this.error.set(null);
    this.api
      .create(this.projectId, {
        supplier_id,
        paid_on,
        method,
        currency,
        reference: reference.trim() || null,
        note: note.trim() || null,
        allocations,
      })
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: (payment) => {
          this.notifier.success(
            this.transloco.translate('supplierPayments.saved', { number: payment.number }),
          );
          void this.router.navigate(this.listLink);
        },
        error: (err: HttpErrorResponse) => {
          this.busy.set(false);
          const body = err.error as { message?: string; errors?: Record<string, string[]> } | null;
          const first = Object.values(body?.errors ?? {})[0]?.[0];
          this.error.set(
            (err.status === 422 ? first : undefined) ??
              (err.status === 409 ? body?.message : undefined) ??
              this.transloco.translate('supplierPayments.error'),
          );
        },
      });
  }
}
