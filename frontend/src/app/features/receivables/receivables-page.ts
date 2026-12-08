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
import { FormBuilder, FormControl, ReactiveFormsModule } from '@angular/forms';
import { ActivatedRoute, RouterLink } from '@angular/router';
import { TranslocoPipe, TranslocoService } from '@jsverse/transloco';
import { InputTextModule } from 'primeng/inputtext';

import { CanDirective } from '../../core/projects/can.directive';
import { Receivable, ReceivablePage, ReceivableQuery, ReceivablesApi } from './receivables-api';

/**
 * What the project owes its customers (ATB-10.1): search, filter by status or by overdue, and
 * move between pages. An admin can move the due date of a debt that is still owed.
 */
@Component({
  selector: 'app-receivables-page',
  imports: [ReactiveFormsModule, RouterLink, TranslocoPipe, InputTextModule, CanDirective],
  templateUrl: './receivables-page.html',
  styleUrl: './receivables-page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class ReceivablesPage implements OnInit {
  private readonly api = inject(ReceivablesApi);
  private readonly transloco = inject(TranslocoService);
  private readonly destroyRef = inject(DestroyRef);
  protected readonly projectId = Number(inject(ActivatedRoute).snapshot.paramMap.get('id'));

  protected readonly page = signal<ReceivablePage | null>(null);
  protected readonly failed = signal(false);
  protected readonly busy = signal(false);
  protected readonly error = signal<string | null>(null);
  /** True when the list on screen is the result of a search or filter. */
  protected readonly filtered = signal(false);
  /** The debt whose due date is being changed, and the date being typed. */
  protected readonly editing = signal<number | null>(null);
  protected readonly newDate = new FormControl('', { nonNullable: true });
  protected readonly homeLink = ['/projects', this.projectId];

  protected readonly filters = inject(FormBuilder).nonNullable.group({
    q: '',
    status: '' as ReceivableQuery['status'],
    overdue: false,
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

  protected startEdit(receivable: Receivable): void {
    this.newDate.setValue(receivable.due_date ?? '');
    this.editing.set(receivable.id);
  }

  protected saveDate(receivable: Receivable): void {
    this.busy.set(true);
    this.error.set(null);
    this.api
      .setDueDate(this.projectId, receivable.id, this.newDate.value)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: () => {
          this.busy.set(false);
          this.editing.set(null);
          this.load(this.page()?.meta.current_page ?? 1);
        },
        error: (err: HttpErrorResponse) => {
          this.busy.set(false);
          const body = err.error as { message?: string; errors?: Record<string, string[]> } | null;
          const reason =
            err.status === 422
              ? Object.values(body?.errors ?? {})[0]?.[0]
              : [403, 409].includes(err.status)
                ? body?.message
                : undefined;
          this.error.set(reason ?? this.transloco.translate('receivables.error'));
        },
      });
  }

  private load(pageNumber: number): void {
    this.failed.set(false);
    const { q, status, overdue } = this.filters.getRawValue();
    this.filtered.set(q.trim() !== '' || !!status || overdue);
    this.api
      .list(this.projectId, { q, status, overdue, page: pageNumber })
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: (page) => this.page.set(page),
        error: () => this.failed.set(true),
      });
  }
}
