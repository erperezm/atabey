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
import { ActivatedRoute, RouterLink } from '@angular/router';
import { TranslocoPipe, TranslocoService } from '@jsverse/transloco';
import { ButtonModule } from 'primeng/button';
import { InputTextModule } from 'primeng/inputtext';
import { Observable, forkJoin } from 'rxjs';

import { Supplier, SuppliersApi } from '../parties/suppliers-api';
import { ExpenseCategoriesApi, ExpenseCategory } from './expense-categories-api';
import { PaymentTerms, TYPES_606 } from './expenses-api';
import {
  RecurringExpense,
  RecurringExpenseInput,
  RecurringExpensesApi,
} from './recurring-expenses-api';

/**
 * Monthly expenses such as rent (ATB-5.9). From the day of the month it falls on, the server makes
 * a draft of each one every month; the draft is reviewed and confirmed in the expenses list. Admin
 * only: the API answers 403 to everyone else.
 */
@Component({
  selector: 'app-recurring-expenses-page',
  imports: [ReactiveFormsModule, RouterLink, TranslocoPipe, ButtonModule, InputTextModule],
  templateUrl: './recurring-expenses-page.html',
  styleUrl: './recurring-expenses-page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class RecurringExpensesPage implements OnInit {
  private readonly api = inject(RecurringExpensesApi);
  private readonly categoriesApi = inject(ExpenseCategoriesApi);
  private readonly suppliersApi = inject(SuppliersApi);
  private readonly transloco = inject(TranslocoService);
  private readonly destroyRef = inject(DestroyRef);
  protected readonly projectId = Number(inject(ActivatedRoute).snapshot.paramMap.get('id'));

  protected readonly items = signal<RecurringExpense[] | null>(null);
  protected readonly categories = signal<ExpenseCategory[]>([]);
  protected readonly suppliers = signal<Supplier[]>([]);
  protected readonly failed = signal(false);
  protected readonly busy = signal(false);
  protected readonly error = signal<string | null>(null);
  /** The one being changed; null while adding a new one. */
  protected readonly editing = signal<RecurringExpense | null>(null);
  protected readonly types606 = TYPES_606;
  protected readonly homeLink = ['/projects', this.projectId, 'expenses'];

  protected readonly form = inject(FormBuilder).nonNullable.group({
    expense_category_id: [null as number | null, Validators.required],
    description: ['', [Validators.required, Validators.maxLength(255)]],
    amount: [null as number | null, [Validators.required, Validators.min(0.01)]],
    currency: ['DOP' as 'DOP' | 'USD'],
    payment_terms: ['cash' as PaymentTerms],
    supplier_id: [null as number | null],
    type_606: [''],
    day_of_month: [1, [Validators.required, Validators.min(1), Validators.max(28)]],
    active: [true],
  });

  ngOnInit(): void {
    forkJoin({
      categories: this.categoriesApi.list(this.projectId),
      suppliers: this.suppliersApi.list(this.projectId, { status: 'active', per_page: 100 }),
    })
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: ({ categories, suppliers }) => {
          this.categories.set(categories);
          this.suppliers.set(suppliers.data);
        },
        error: () => this.failed.set(true),
      });
    this.reload();
  }

  protected edit(item: RecurringExpense): void {
    this.editing.set(item);
    this.form.setValue({
      expense_category_id: item.category.id,
      description: item.description,
      amount: Number(item.amount),
      currency: item.currency,
      payment_terms: item.payment_terms,
      supplier_id: item.supplier?.id ?? null,
      type_606: item.type_606 ?? '',
      day_of_month: item.day_of_month,
      active: item.active,
    });
  }

  protected cancel(): void {
    this.editing.set(null);
    this.resetForm();
  }

  protected save(): void {
    if (this.form.invalid || this.busy()) {
      this.form.markAllAsTouched();
      return;
    }
    const input = this.input();
    const current = this.editing();
    this.run(
      current === null
        ? this.api.create(this.projectId, input)
        : this.api.update(this.projectId, current.id, input),
      () => this.cancel(),
    );
  }

  /** Switches one on or off without opening it. */
  protected toggle(item: RecurringExpense): void {
    this.run(
      this.api.update(this.projectId, item.id, {
        expense_category_id: item.category.id,
        description: item.description,
        amount: Number(item.amount),
        currency: item.currency,
        payment_terms: item.payment_terms,
        supplier_id: item.supplier?.id ?? null,
        type_606: item.type_606,
        day_of_month: item.day_of_month,
        active: !item.active,
      }),
    );
  }

  protected remove(item: RecurringExpense): void {
    this.run(this.api.remove(this.projectId, item.id), () => {
      if (this.editing()?.id === item.id) this.cancel();
    });
  }

  private input(): RecurringExpenseInput {
    const value = this.form.getRawValue();
    return {
      expense_category_id: value.expense_category_id as number,
      description: value.description.trim(),
      amount: value.amount as number,
      currency: value.currency,
      payment_terms: value.payment_terms,
      supplier_id: value.payment_terms === 'credit' ? value.supplier_id : null,
      type_606: value.type_606 || null,
      day_of_month: value.day_of_month,
      active: value.active,
    };
  }

  private resetForm(): void {
    this.form.reset({
      expense_category_id: null,
      description: '',
      amount: null,
      currency: 'DOP',
      payment_terms: 'cash',
      supplier_id: null,
      type_606: '',
      day_of_month: 1,
      active: true,
    });
  }

  private run(call: Observable<unknown>, done?: () => void): void {
    this.busy.set(true);
    this.error.set(null);
    call.pipe(takeUntilDestroyed(this.destroyRef)).subscribe({
      next: () => {
        this.busy.set(false);
        done?.();
        this.reload();
      },
      error: (e: HttpErrorResponse) => {
        this.busy.set(false);
        const body = e.error as { message?: string; errors?: Record<string, string[]> } | null;
        const first = body?.errors ? Object.values(body.errors)[0]?.[0] : undefined;
        this.error.set(first ?? body?.message ?? this.transloco.translate('recurring.error'));
      },
    });
  }

  private reload(): void {
    this.failed.set(false);
    this.api
      .list(this.projectId)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({ next: (r) => this.items.set(r.data), error: () => this.failed.set(true) });
  }
}
