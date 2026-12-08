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

import { CanDirective } from '../../core/projects/can.directive';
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
  protected readonly homeLink = ['/projects', this.projectId];

  private readonly fb = inject(FormBuilder).nonNullable;
  protected readonly addForm = this.fb.group({
    name: ['', [Validators.required, Validators.maxLength(80)]],
  });
  protected readonly renameForm = this.fb.group({
    name: ['', [Validators.required, Validators.maxLength(80)]],
  });

  ngOnInit(): void {
    this.reload();
  }

  protected add(): void {
    if (this.addForm.invalid || this.busy()) {
      this.addForm.markAllAsTouched();
      return;
    }
    this.run(this.api.create(this.projectId, this.addForm.getRawValue().name.trim()), () =>
      this.addForm.reset(),
    );
  }

  protected startRename(category: ExpenseCategory): void {
    this.deleting.set(null);
    this.error.set(null);
    this.renameForm.setValue({ name: category.name });
    this.editing.set(category.id);
  }

  protected rename(category: ExpenseCategory): void {
    if (this.renameForm.invalid || this.busy()) {
      this.renameForm.markAllAsTouched();
      return;
    }
    this.run(
      this.api.rename(this.projectId, category.id, this.renameForm.getRawValue().name.trim()),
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
