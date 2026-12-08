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
import { ExpenseCategoriesApi, ExpenseCategory } from './expense-categories-api';
import { Expense, ExpensePage, ExpenseQuery, ExpensesApi } from './expenses-api';

/**
 * The general expenses of a project (ATB-5.8): search, filter by status, category and dates,
 * and move between pages. Whoever may change a draft (its creator, or an admin) can confirm or
 * delete it from here; the server decides all of it again.
 */
@Component({
  selector: 'app-expenses-page',
  imports: [ReactiveFormsModule, RouterLink, TranslocoPipe, InputTextModule, CanDirective],
  templateUrl: './expenses-page.html',
  styleUrl: './expenses-page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class ExpensesPage implements OnInit {
  private readonly api = inject(ExpensesApi);
  private readonly categoriesApi = inject(ExpenseCategoriesApi);
  private readonly transloco = inject(TranslocoService);
  private readonly destroyRef = inject(DestroyRef);
  protected readonly projectId = Number(inject(ActivatedRoute).snapshot.paramMap.get('id'));

  protected readonly page = signal<ExpensePage | null>(null);
  protected readonly categories = signal<ExpenseCategory[]>([]);
  protected readonly failed = signal(false);
  protected readonly busy = signal(false);
  protected readonly error = signal<string | null>(null);
  /** The expense asking to be deleted. */
  protected readonly deleting = signal<number | null>(null);
  /** True when the list on screen is the result of a search or filter. */
  protected readonly filtered = signal(false);
  protected readonly homeLink = ['/projects', this.projectId];

  protected readonly filters = inject(FormBuilder).nonNullable.group({
    q: '',
    category_id: null as number | null,
    status: '' as ExpenseQuery['status'],
    from: '',
    to: '',
  });

  ngOnInit(): void {
    this.categoriesApi
      .list(this.projectId)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe((categories) => this.categories.set(categories));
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

  protected confirm(expense: Expense): void {
    this.run(this.api.confirm(this.projectId, expense.id), () => undefined);
  }

  protected remove(expense: Expense): void {
    this.run(this.api.remove(this.projectId, expense.id), () => this.deleting.set(null));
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
        const body = err.error as { message?: string; errors?: Record<string, string[]> } | null;
        const reason =
          err.status === 422
            ? Object.values(body?.errors ?? {})[0]?.[0]
            : [403, 409].includes(err.status)
              ? body?.message
              : undefined;
        this.error.set(reason ?? this.transloco.translate('expenses.error'));
      },
    });
  }

  private load(pageNumber: number): void {
    this.failed.set(false);
    const { q, category_id, status, from, to } = this.filters.getRawValue();
    this.filtered.set(q.trim() !== '' || category_id !== null || !!status || !!from || !!to);
    this.api
      .list(this.projectId, { q, category_id, status, from, to, page: pageNumber })
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: (page) => this.page.set(page),
        error: () => this.failed.set(true),
      });
  }
}
