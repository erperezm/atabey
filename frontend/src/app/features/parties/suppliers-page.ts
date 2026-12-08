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
import { SupplierPage, SupplierQuery, SuppliersApi } from './suppliers-api';

/**
 * The suppliers of a project (ATB-4.1): search by name, contact or tax id, filter by status and
 * move between pages. Adding, editing and deleting show only to the roles that may.
 */
@Component({
  selector: 'app-suppliers-page',
  imports: [ReactiveFormsModule, RouterLink, TranslocoPipe, InputTextModule, CanDirective],
  templateUrl: './suppliers-page.html',
  styleUrl: './suppliers-page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class SuppliersPage implements OnInit {
  private readonly api = inject(SuppliersApi);
  private readonly transloco = inject(TranslocoService);
  private readonly destroyRef = inject(DestroyRef);
  protected readonly projectId = Number(inject(ActivatedRoute).snapshot.paramMap.get('id'));

  protected readonly page = signal<SupplierPage | null>(null);
  protected readonly failed = signal(false);
  protected readonly error = signal<string | null>(null);
  /** The supplier asking to be deleted. */
  protected readonly deleting = signal<number | null>(null);
  /** True when the list on screen is the result of a search or filter. */
  protected readonly filtered = signal(false);
  protected readonly homeLink = ['/projects', this.projectId];

  protected readonly filters = inject(FormBuilder).nonNullable.group({
    q: '',
    status: '' as SupplierQuery['status'],
  });

  ngOnInit(): void {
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

  /** A tax id as people write it: 123-45678-9 for an RNC, 001-0000000-9 for a cédula. */
  protected formatDocument(type: string, digits: string): string {
    return type === 'rnc'
      ? digits.replace(/^(\d{1})(\d{2})(\d{5})(\d)$/, '$1-$2-$3-$4')
      : digits.replace(/^(\d{3})(\d{7})(\d)$/, '$1-$2-$3');
  }

  protected remove(id: number): void {
    this.error.set(null);
    this.api
      .remove(this.projectId, id)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: () => {
          this.deleting.set(null);
          this.load(this.page()?.meta.current_page ?? 1);
        },
        error: (err: HttpErrorResponse) =>
          // A supplier with expenses is kept (409): the server says why in one sentence.
          this.error.set(
            (err.status === 409
              ? (err.error as { message?: string } | null)?.message
              : undefined) ?? this.transloco.translate('suppliers.deleteError'),
          ),
      });
  }

  private load(pageNumber: number): void {
    this.failed.set(false);
    const { q, status } = this.filters.getRawValue();
    this.filtered.set(q.trim() !== '' || !!status);
    this.api
      .list(this.projectId, { q, status, page: pageNumber })
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: (page) => this.page.set(page),
        error: () => this.failed.set(true),
      });
  }
}
