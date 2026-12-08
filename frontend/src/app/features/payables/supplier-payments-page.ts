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
import { Supplier, SuppliersApi } from '../parties/suppliers-api';
import { SupplierPayment, SupplierPaymentPage, SupplierPaymentsApi } from './supplier-payments-api';

/**
 * The payments made to suppliers (ATB-10.2): filter by supplier, see what each paid and its
 * exchange difference, void one with a reason, and delete a voided one.
 */
@Component({
  selector: 'app-supplier-payments-page',
  imports: [ReactiveFormsModule, RouterLink, TranslocoPipe, CanDirective, VoidPanel],
  templateUrl: './supplier-payments-page.html',
  styleUrl: './supplier-payments-page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class SupplierPaymentsPage implements OnInit {
  private readonly api = inject(SupplierPaymentsApi);
  private readonly suppliersApi = inject(SuppliersApi);
  private readonly transloco = inject(TranslocoService);
  private readonly destroyRef = inject(DestroyRef);
  protected readonly projectId = Number(inject(ActivatedRoute).snapshot.paramMap.get('id'));

  protected readonly page = signal<SupplierPaymentPage | null>(null);
  protected readonly suppliers = signal<Supplier[]>([]);
  protected readonly failed = signal(false);
  protected readonly busy = signal(false);
  protected readonly error = signal<string | null>(null);
  protected readonly deleting = signal<number | null>(null);
  protected readonly filtered = signal(false);
  protected readonly homeLink = ['/projects', this.projectId];

  protected readonly filters = inject(FormBuilder).nonNullable.group({
    supplier_id: null as number | null,
    voided: '' as '' | '0' | '1',
  });

  ngOnInit(): void {
    this.suppliersApi
      .list(this.projectId, { status: 'active', per_page: 100 })
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe((suppliers) => this.suppliers.set(suppliers.data));
    this.load(1);
  }

  protected search(): void {
    this.load(1);
  }

  protected goTo(pageNumber: number): void {
    this.load(pageNumber);
  }

  protected voidIt(payment: SupplierPayment, reason: string): void {
    this.run(this.api.void(this.projectId, payment.id, reason), () => undefined);
  }

  protected remove(payment: SupplierPayment): void {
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
            : this.transloco.translate('supplierPayments.error'),
        );
      },
    });
  }

  private load(pageNumber: number): void {
    this.failed.set(false);
    const { supplier_id, voided } = this.filters.getRawValue();
    this.filtered.set(supplier_id !== null || voided !== '');
    this.api
      .list(this.projectId, {
        supplier_id,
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
