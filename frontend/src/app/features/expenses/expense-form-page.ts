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
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { TranslocoPipe, TranslocoService } from '@jsverse/transloco';
import { ButtonModule } from 'primeng/button';
import { InputTextModule } from 'primeng/inputtext';
import { Observable, forkJoin, of } from 'rxjs';

import { Notifier } from '../../core/notifications/notifier';
import { CanDirective } from '../../core/projects/can.directive';
import { VoidPanel } from '../../core/ui/void-panel';
import { Supplier, SuppliersApi } from '../parties/suppliers-api';
import { ExpenseCategoriesApi, ExpenseCategory } from './expense-categories-api';
import { Expense, ExpenseInput, ExpensesApi, PaymentTerms, TYPES_606 } from './expenses-api';

/** Today as `YYYY-MM-DD` in the browser's own calendar, the default date of a new expense. */
const today = (): string => {
  const now = new Date();
  const month = String(now.getMonth() + 1).padStart(2, '0');
  const day = String(now.getDate()).padStart(2, '0');
  return `${now.getFullYear()}-${month}-${day}`;
};

/**
 * Creates or edits a general expense (ATB-5.8). The same form serves both: with an `expenseId`
 * in the address it loads that expense. Only a draft can be changed; a confirmed expense is
 * shown read-only. The server checks everything again and answers the reason when it refuses.
 */
@Component({
  selector: 'app-expense-form-page',
  imports: [
    ReactiveFormsModule,
    RouterLink,
    TranslocoPipe,
    ButtonModule,
    InputTextModule,
    CanDirective,
    VoidPanel,
  ],
  templateUrl: './expense-form-page.html',
  styleUrl: './expense-form-page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class ExpenseFormPage implements OnInit {
  private readonly expenses = inject(ExpensesApi);
  private readonly categoriesApi = inject(ExpenseCategoriesApi);
  private readonly suppliersApi = inject(SuppliersApi);
  private readonly notifier = inject(Notifier);
  private readonly transloco = inject(TranslocoService);
  private readonly router = inject(Router);
  private readonly destroyRef = inject(DestroyRef);
  private readonly params = inject(ActivatedRoute).snapshot.paramMap;

  protected readonly projectId = Number(this.params.get('id'));
  /** The expense being edited; null when creating. */
  protected readonly expenseId = this.params.get('expenseId')
    ? Number(this.params.get('expenseId'))
    : null;
  /** The expense being edited, once loaded. */
  protected readonly expense = signal<Expense | null>(null);
  protected readonly categories = signal<ExpenseCategory[]>([]);
  protected readonly suppliers = signal<Supplier[]>([]);
  protected readonly loaded = signal(false);
  protected readonly failed = signal(false);
  protected readonly busy = signal(false);
  /** Messages of the server by field, plus `_` for a failure without a field. */
  protected readonly errors = signal<Record<string, string>>({});
  protected readonly listLink = ['/projects', this.projectId, 'expenses'];
  protected readonly types606 = TYPES_606;

  protected readonly form = inject(FormBuilder).nonNullable.group({
    expense_date: [today(), Validators.required],
    expense_category_id: [null as number | null, Validators.required],
    description: ['', [Validators.required, Validators.maxLength(255)]],
    amount: [null as number | null, [Validators.required, Validators.min(0.01)]],
    currency: ['DOP' as 'DOP' | 'USD'],
    payment_terms: ['cash' as PaymentTerms],
    supplier_id: [null as number | null],
    receipt_number: ['', Validators.maxLength(40)],
    type_606: [''],
  });

  ngOnInit(): void {
    const expense$: Observable<Expense | null> =
      this.expenseId === null ? of(null) : this.expenses.get(this.projectId, this.expenseId);

    forkJoin({
      categories: this.categoriesApi.list(this.projectId),
      suppliers: this.suppliersApi.list(this.projectId, { status: 'active', per_page: 100 }),
      expense: expense$,
    })
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: ({ categories, suppliers, expense }) => {
          this.categories.set(categories);
          this.suppliers.set(suppliers.data);
          if (expense) this.fill(expense);
          this.loaded.set(true);
        },
        error: () => this.failed.set(true),
      });
  }

  /** True when the expense on screen can no longer be changed (confirmed, voided, not yours). */
  protected readOnly(): boolean {
    const current = this.expense();
    return current !== null && !current.editable;
  }

  /** Voids the confirmed expense: it stays on record but stops counting. */
  protected voidIt(reason: string): void {
    if (this.expenseId === null || this.busy()) return;
    this.busy.set(true);
    this.errors.set({});
    this.expenses
      .void(this.projectId, this.expenseId, reason)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: (expense) => {
          this.busy.set(false);
          this.expense.set(expense);
          this.notifier.success(this.transloco.translate('expenses.voided'));
        },
        error: (err: HttpErrorResponse) => {
          this.busy.set(false);
          const body = err.error as { message?: string } | null;
          this.errors.set({ void: body?.message ?? this.transloco.translate('expenses.error') });
        },
      });
  }

  protected save(): void {
    if (this.form.invalid || this.busy() || this.readOnly()) {
      this.form.markAllAsTouched();
      return;
    }
    this.busy.set(true);
    this.errors.set({});

    const value = this.form.getRawValue();
    const input: ExpenseInput = {
      expense_date: value.expense_date,
      expense_category_id: value.expense_category_id as number,
      description: value.description.trim(),
      amount: value.amount as number,
      currency: value.currency,
      payment_terms: value.payment_terms,
      supplier_id: value.supplier_id,
      receipt_number: value.receipt_number.trim() || null,
      type_606: value.type_606 || null,
    };
    const request =
      this.expenseId === null
        ? this.expenses.create(this.projectId, input)
        : this.expenses.update(this.projectId, this.expenseId, input);

    request.pipe(takeUntilDestroyed(this.destroyRef)).subscribe({
      next: () => {
        this.notifier.success(this.transloco.translate('expenses.saved'));
        void this.router.navigate(this.listLink);
      },
      error: (err: HttpErrorResponse) => {
        this.busy.set(false);
        const body = err.error as {
          message?: string;
          errors?: Record<string, string[]>;
        } | null;
        const first = Object.fromEntries(
          Object.entries(body?.errors ?? {}).map(([field, messages]) => [field, messages[0]]),
        );
        this.errors.set(
          err.status === 422 && Object.keys(first).length > 0
            ? first
            : { _: body?.message ?? this.transloco.translate('expenses.error') },
        );
      },
    });
  }

  private fill(expense: Expense): void {
    this.expense.set(expense);
    this.form.setValue({
      expense_date: expense.expense_date,
      expense_category_id: expense.category.id,
      description: expense.description,
      amount: Number(expense.amount),
      currency: expense.currency,
      payment_terms: expense.payment_terms,
      supplier_id: expense.supplier?.id ?? null,
      receipt_number: expense.receipt_number ?? '',
      type_606: expense.type_606 ?? '',
    });
    if (!expense.editable) this.form.disable();
  }
}
