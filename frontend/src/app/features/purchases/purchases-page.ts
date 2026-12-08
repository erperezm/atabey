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

import { CanDirective } from '../../core/projects/can.directive';
import { Supplier, SuppliersApi } from '../parties/suppliers-api';
import { Purchase, PurchasePage, PurchaseQuery, PurchasesApi } from './purchases-api';

/**
 * The purchases of a project (ATB-5.1): search, filter by status, supplier and dates, and move
 * between pages. Whoever may change a draft (its creator, or an admin) gets the edit link and,
 * with the permission, the delete button; the server decides all of it again.
 */
@Component({
  selector: 'app-purchases-page',
  imports: [ReactiveFormsModule, RouterLink, TranslocoPipe, InputTextModule, CanDirective],
  templateUrl: './purchases-page.html',
  styleUrl: './purchases-page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class PurchasesPage implements OnInit {
  private readonly api = inject(PurchasesApi);
  private readonly suppliersApi = inject(SuppliersApi);
  private readonly transloco = inject(TranslocoService);
  private readonly destroyRef = inject(DestroyRef);
  protected readonly projectId = Number(inject(ActivatedRoute).snapshot.paramMap.get('id'));

  protected readonly page = signal<PurchasePage | null>(null);
  protected readonly suppliers = signal<Supplier[]>([]);
  protected readonly failed = signal(false);
  protected readonly busy = signal(false);
  protected readonly error = signal<string | null>(null);
  /** The purchase asking to be deleted. */
  protected readonly deleting = signal<number | null>(null);
  /** True when the list on screen is the result of a search or filter. */
  protected readonly filtered = signal(false);
  protected readonly homeLink = ['/projects', this.projectId];

  protected readonly filters = inject(FormBuilder).nonNullable.group({
    q: '',
    supplier_id: null as number | null,
    status: '' as PurchaseQuery['status'],
    from: '',
    to: '',
  });

  ngOnInit(): void {
    this.suppliersApi
      .list(this.projectId, { per_page: 100 })
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe((suppliers) => this.suppliers.set(suppliers.data));
    this.load(1);
  }

  protected search(): void {
    this.load(1);
  }

  protected clear(): void {
    this.filters.reset();
    this.load(1);
  }

  protected goTo(pageNumber: number): void {
    this.load(pageNumber);
  }

  protected remove(purchase: Purchase): void {
    this.busy.set(true);
    this.error.set(null);
    this.api
      .remove(this.projectId, purchase.id)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: () => {
          this.busy.set(false);
          this.deleting.set(null);
          this.load(this.page()?.meta.current_page ?? 1);
        },
        error: (err: HttpErrorResponse) => {
          this.busy.set(false);
          const body = err.error as { message?: string } | null;
          this.error.set(
            ([403, 409].includes(err.status) ? body?.message : undefined) ??
              this.transloco.translate('purchases.error'),
          );
        },
      });
  }

  private load(pageNumber: number): void {
    this.failed.set(false);
    const { q, supplier_id, status, from, to } = this.filters.getRawValue();
    this.filtered.set(q.trim() !== '' || supplier_id !== null || !!status || !!from || !!to);
    this.api
      .list(this.projectId, { q, supplier_id, status, from, to, page: pageNumber })
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: (page) => this.page.set(page),
        error: () => this.failed.set(true),
      });
  }
}
