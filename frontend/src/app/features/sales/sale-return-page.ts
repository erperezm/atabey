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
import { FormArray, FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { TranslocoPipe, TranslocoService } from '@jsverse/transloco';
import { ButtonModule } from 'primeng/button';
import { InputTextModule } from 'primeng/inputtext';

import { Notifier } from '../../core/notifications/notifier';
import { PAYMENT_METHODS, PaymentMethod } from '../receivables/customer-payments-api';
import { CustomerReturnsApi, Returnable } from './customer-returns-api';

/** Today as `YYYY-MM-DD` in the browser's own calendar, the default date of a return. */
const today = (): string => {
  const now = new Date();
  const month = String(now.getMonth() + 1).padStart(2, '0');
  const day = String(now.getDate()).padStart(2, '0');
  return `${now.getFullYear()}-${month}-${day}`;
};

/**
 * Records the goods a customer brings back from a sale (ATB-8.4): the operator types how much of
 * each line came back and why. The goods go back to their batch, and what the customer gets back
 * first takes down what they still owe on the sale; the rest is handed back in money. The server
 * works out the amounts and checks everything again.
 */
@Component({
  selector: 'app-sale-return-page',
  imports: [ReactiveFormsModule, RouterLink, TranslocoPipe, ButtonModule, InputTextModule],
  templateUrl: './sale-return-page.html',
  styleUrl: './sale-return-page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class SaleReturnPage implements OnInit {
  private readonly api = inject(CustomerReturnsApi);
  private readonly notifier = inject(Notifier);
  private readonly transloco = inject(TranslocoService);
  private readonly router = inject(Router);
  private readonly destroyRef = inject(DestroyRef);
  private readonly params = inject(ActivatedRoute).snapshot.paramMap;

  protected readonly projectId = Number(this.params.get('id'));
  protected readonly saleId = Number(this.params.get('saleId'));
  protected readonly listLink = ['/projects', this.projectId, 'sales'];
  protected readonly methods = PAYMENT_METHODS;
  protected readonly data = signal<Returnable | null>(null);
  protected readonly failed = signal(false);
  protected readonly busy = signal(false);
  /** Messages of the server by field, plus `_` for a failure without a field. */
  protected readonly errors = signal<Record<string, string>>({});
  /** Whether anything was typed to return, so the button only works then. */
  protected readonly anything = computed(() =>
    this.data()?.lines.some((l) => Number(l.remaining) > 0),
  );

  private readonly fb = inject(FormBuilder).nonNullable;
  protected readonly form = this.fb.group({
    returned_on: [today(), Validators.required],
    reason: ['', [Validators.required, Validators.maxLength(255)]],
    refund_method: ['cash' as PaymentMethod],
    quantities: this.fb.array([this.fb.control(0)]),
  });

  protected get quantities(): FormArray {
    return this.form.controls.quantities as unknown as FormArray;
  }

  ngOnInit(): void {
    this.api
      .returnable(this.projectId, this.saleId)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: (data) => {
          this.data.set(data);
          this.quantities.clear();
          data.lines.forEach((line) =>
            this.quantities.push(
              this.fb.control({ value: 0, disabled: Number(line.remaining) <= 0 }, [
                Validators.min(0),
                Validators.max(Number(line.remaining)),
              ]),
            ),
          );
        },
        error: () => this.failed.set(true),
      });
  }

  protected save(): void {
    const data = this.data();
    if (!data || this.form.invalid || this.busy()) {
      this.form.markAllAsTouched();
      return;
    }
    const value = this.form.getRawValue();
    const lines = data.lines
      .map((line, i) => ({
        sale_line_id: line.sale_line_id,
        quantity: Number(value.quantities[i]),
      }))
      .filter((line) => line.quantity > 0);
    if (lines.length === 0) {
      this.errors.set({ lines: this.transloco.translate('saleReturn.nothing') });
      return;
    }
    this.busy.set(true);
    this.errors.set({});
    this.api
      .create(this.projectId, this.saleId, {
        returned_on: value.returned_on,
        reason: value.reason.trim(),
        refund_method: value.refund_method,
        lines,
      })
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: (made) => {
          this.notifier.success(
            this.transloco.translate('saleReturn.saved', { reference: made.reference }),
          );
          void this.router.navigate(this.listLink);
        },
        error: (err: HttpErrorResponse) => {
          this.busy.set(false);
          const body = err.error as { message?: string; errors?: Record<string, string[]> } | null;
          const first = Object.fromEntries(
            Object.entries(body?.errors ?? {}).map(([field, messages]) => [field, messages[0]]),
          );
          this.errors.set(
            err.status === 422 && Object.keys(first).length > 0
              ? first
              : { _: body?.message ?? this.transloco.translate('saleReturn.error') },
          );
        },
      });
  }

  /** The first server message about the quantity of a line, if any. */
  protected lineError(index: number): string | undefined {
    return this.errors()[`lines.${index}.quantity`];
  }
}
