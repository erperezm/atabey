import { HttpErrorResponse } from '@angular/common/http';
import {
  ChangeDetectionStrategy,
  Component,
  DestroyRef,
  OnInit,
  inject,
  signal,
} from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { FormBuilder, ReactiveFormsModule } from '@angular/forms';
import { ActivatedRoute, RouterLink } from '@angular/router';
import { TranslocoPipe, TranslocoService } from '@jsverse/transloco';
import { Observable } from 'rxjs';

import { CanDirective } from '../../core/projects/can.directive';
import { VoidPanel } from '../../core/ui/void-panel';
import { Customer, CustomersApi } from '../parties/customers-api';
import { CustomerPayment, CustomerPaymentPage, CustomerPaymentsApi } from './customer-payments-api';

/**
 * The collections from customers (ATB-11.2): filter by customer, see which invoices each paid,
 * print its receipt, void one with a reason, and delete a voided one.
 */
@Component({
  selector: 'app-customer-payments-page',
  imports: [ReactiveFormsModule, RouterLink, TranslocoPipe, CanDirective, VoidPanel],
  templateUrl: './customer-payments-page.html',
  styleUrl: './customer-payments-page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class CustomerPaymentsPage implements OnInit {
  private readonly api = inject(CustomerPaymentsApi);
  private readonly customersApi = inject(CustomersApi);
  private readonly transloco = inject(TranslocoService);
  private readonly destroyRef = inject(DestroyRef);
  protected readonly projectId = Number(inject(ActivatedRoute).snapshot.paramMap.get('id'));

  protected readonly page = signal<CustomerPaymentPage | null>(null);
  protected readonly customers = signal<Customer[]>([]);
  protected readonly failed = signal(false);
  protected readonly busy = signal(false);
  protected readonly error = signal<string | null>(null);
  protected readonly deleting = signal<number | null>(null);
  protected readonly filtered = signal(false);
  protected readonly homeLink = ['/projects', this.projectId];

  protected readonly filters = inject(FormBuilder).nonNullable.group({
    customer_id: null as number | null,
    voided: '' as '' | '0' | '1',
  });

  ngOnInit(): void {
    this.customersApi
      .list(this.projectId, { status: 'active' })
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe((customers) => this.customers.set(customers.data));
    this.load(1);
  }

  protected search(): void {
    this.load(1);
  }

  protected goTo(pageNumber: number): void {
    this.load(pageNumber);
  }

  protected voidIt(payment: CustomerPayment, reason: string): void {
    this.run(this.api.void(this.projectId, payment.id, reason), () => undefined);
  }

  protected remove(payment: CustomerPayment): void {
    this.run(this.api.remove(this.projectId, payment.id), () => this.deleting.set(null));
  }

  /** Runs a change, then shows the fresh page; shows the server's reason when it refuses. */
  private run(request: Observable<unknown>, done: () => void): void {
    this.busy.set(true);
    this.error.set(null);
    request.pipe(takeUntilDestroyed(this.destroyRef)).subscribe({
      next: () => {
        this.busy.set(false);
        done();
        this.load(this.page()?.meta.current_page ?? 1);
      },
      error: (err: HttpErrorResponse) => {
        this.busy.set(false);
        const body = err.error as { message?: string } | null;
        this.error.set(
          [403, 409, 422].includes(err.status) && body?.message
            ? body.message
            : this.transloco.translate('customerPayments.error'),
        );
      },
    });
  }

  private load(pageNumber: number): void {
    this.failed.set(false);
    const { customer_id, voided } = this.filters.getRawValue();
    this.filtered.set(customer_id !== null || voided !== '');
    this.api
      .list(this.projectId, {
        customer_id,
        voided: voided === '' ? null : voided === '1',
        page: pageNumber,
      })
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: (page) => this.page.set(page),
        error: () => this.failed.set(true),
      });
  }
}
