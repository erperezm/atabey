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
import { Observable } from 'rxjs';
import { TranslocoPipe, TranslocoService } from '@jsverse/transloco';
import { ButtonModule } from 'primeng/button';
import { InputTextModule } from 'primeng/inputtext';

import { Account, AccountsApi } from '../accounting/accounts-api';
import { CanDirective } from '../../core/projects/can.directive';
import { ProjectPermissions } from '../../core/projects/project-permissions';
import { ExpenseCategory, ExpenseCategoriesApi } from './expense-categories-api';

/**
 * Expense categories (ATB-5.8): everyone reads the list; the buttons to add, rename and delete
 * show only to those whose role allows it. The API enforces the same rules.
 */
@Component({
  selector: 'app-expense-categories-page',
  imports: [
    ReactiveFormsModule,
    RouterLink,
    TranslocoPipe,
    ButtonModule,
    InputTextModule,
    CanDirective,
  ],
  templateUrl: './expense-categories-page.html',
  styleUrl: './expense-categories-page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class ExpenseCategoriesPage implements OnInit {
  private readonly api = inject(ExpenseCategoriesApi);
  private readonly accountsApi = inject(AccountsApi);
  private readonly permissions = inject(ProjectPermissions);
  private readonly transloco = inject(TranslocoService);
  private readonly destroyRef = inject(DestroyRef);
  private readonly projectId = Number(inject(ActivatedRoute).snapshot.paramMap.get('id'));

  protected readonly categories = signal<ExpenseCategory[] | null>(null);
  protected readonly failed = signal(false);
  protected readonly busy = signal(false);
  protected readonly error = signal<string | null>(null);
  /** The category being renamed, and the one asking to be deleted. */
  protected readonly editing = signal<number | null>(null);
  protected readonly deleting = signal<number | null>(null);
  /** Active expense accounts to choose from; empty for those who may not read the chart (only the admin may). */
  protected readonly accounts = signal<Account[]>([]);
  protected readonly homeLink = ['/projects', this.projectId];

  private readonly fb = inject(FormBuilder).nonNullable;
  protected readonly addForm = this.fb.group({
    name: ['', [Validators.required, Validators.maxLength(80)]],
    account_id: [''],
  });
  protected readonly renameForm = this.fb.group({
    name: ['', [Validators.required, Validators.maxLength(80)]],
    account_id: [''],
  });

  ngOnInit(): void {
    this.reload();
    if (this.permissions.can('accounts.view')) {
      this.accountsApi
        .list(this.projectId)
        .pipe(takeUntilDestroyed(this.destroyRef))
        .subscribe((accounts) =>
          this.accounts.set(accounts.filter((a) => a.type === 'expense' && a.active)),
        );
    }
  }

  /** The account a category posts to, for the list. */
  protected accountLabel(category: ExpenseCategory): string {
    const account = this.accounts().find((a) => a.id === category.account_id);
    return account ? `${account.code} ${account.name}` : '';
  }

  /** What the form sends for the account: nothing when the user cannot choose, else an id or null. */
  private accountChoice(value: string): number | null | undefined {
    if (!this.permissions.can('accounts.manage')) {
      return undefined;
    }
    return value === '' ? null : Number(value);
  }

  protected add(): void {
    if (this.addForm.invalid || this.busy()) {
      this.addForm.markAllAsTouched();
      return;
    }
    const value = this.addForm.getRawValue();
    this.run(
      this.api.create(this.projectId, value.name.trim(), this.accountChoice(value.account_id)),
      () => this.addForm.reset(),
    );
  }

  protected startRename(category: ExpenseCategory): void {
    this.deleting.set(null);
    this.error.set(null);
    this.renameForm.setValue({
      name: category.name,
      account_id: category.account_id ? String(category.account_id) : '',
    });
    this.editing.set(category.id);
  }

  protected rename(category: ExpenseCategory): void {
    if (this.renameForm.invalid || this.busy()) {
      this.renameForm.markAllAsTouched();
      return;
    }
    const value = this.renameForm.getRawValue();
    this.run(
      this.api.rename(
        this.projectId,
        category.id,
        value.name.trim(),
        this.accountChoice(value.account_id),
      ),
      () => this.editing.set(null),
    );
  }

  protected remove(category: ExpenseCategory): void {
    this.run(this.api.remove(this.projectId, category.id), () => this.deleting.set(null));
  }

  /** Runs a change, then shows the fresh list; shows the server's reason when it refuses. */
  private run(request: Observable<unknown>, done: () => void): void {
    this.busy.set(true);
    this.error.set(null);
    request.pipe(takeUntilDestroyed(this.destroyRef)).subscribe({
      next: () => {
        this.busy.set(false);
        done();
        this.reload();
      },
      error: (err: HttpErrorResponse) => {
        this.busy.set(false);
        const body = err.error as { message?: string; errors?: Record<string, string[]> } | null;
        // A refused change (422) names the field; a conflict (409) says why in one sentence.
        const reason =
          err.status === 422
            ? Object.values(body?.errors ?? {})[0]?.[0]
            : err.status === 409
              ? body?.message
              : undefined;
        this.error.set(reason ?? this.transloco.translate('expenseCategories.error'));
      },
    });
  }

  private reload(): void {
    this.failed.set(false);
    this.api
      .list(this.projectId)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: (categories) => this.categories.set(categories),
        error: () => this.failed.set(true),
      });
  }
}
