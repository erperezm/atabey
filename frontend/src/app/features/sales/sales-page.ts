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
import { InputTextModule } from 'primeng/inputtext';
import { Observable } from 'rxjs';

import { CanDirective } from '../../core/projects/can.directive';
import { VoidPanel } from '../../core/ui/void-panel';
import { Customer, CustomersApi } from '../parties/customers-api';
import { SalePage, SaleRow, SalesApi } from './sales-api';

/**
 * The invoices of a project (ATB-13.10): filter by customer and dates, open or print one, void
 * one with a reason (the goods go back to their batches and the payment is reversed) and delete
 * a voided one after review.
 */
@Component({
  selector: 'app-sales-page',
  imports: [
    ReactiveFormsModule,
    RouterLink,
    TranslocoPipe,
    InputTextModule,
    CanDirective,
    VoidPanel,
  ],
  templateUrl: './sales-page.html',
  styleUrl: './sales-page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class SalesPage implements OnInit {
  private readonly api = inject(SalesApi);
  private readonly customersApi = inject(CustomersApi);
  private readonly transloco = inject(TranslocoService);
  private readonly destroyRef = inject(DestroyRef);
  protected readonly projectId = Number(inject(ActivatedRoute).snapshot.paramMap.get('id'));

  protected readonly page = signal<SalePage | null>(null);
  protected readonly customers = signal<Customer[]>([]);
  protected readonly failed = signal(false);
  protected readonly busy = signal(false);
  protected readonly error = signal<string | null>(null);
  protected readonly deleting = signal<number | null>(null);
  protected readonly filtered = signal(false);
  protected readonly homeLink = ['/projects', this.projectId];

  protected readonly filters = inject(FormBuilder).nonNullable.group({
    customer_id: null as number | null,
    from: '',
    to: '',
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

  protected voidIt(sale: SaleRow, reason: string): void {
    this.run(this.api.void(this.projectId, sale.id, reason), () => undefined);
  }

  protected remove(sale: SaleRow): void {
    this.run(this.api.remove(this.projectId, sale.id), () => this.deleting.set(null));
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
            : this.transloco.translate('sales.error'),
        );
      },
    });
  }

  private load(pageNumber: number): void {
    this.failed.set(false);
    const { customer_id, from, to } = this.filters.getRawValue();
    this.filtered.set(customer_id !== null || from !== '' || to !== '');
    this.api
      .list(this.projectId, { customer_id, from, to, page: pageNumber })
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: (page) => this.page.set(page),
        error: () => this.failed.set(true),
      });
  }
}
