import { HttpErrorResponse } from '@angular/common/http';
import {
  ChangeDetectionStrategy,
  Component,
  DestroyRef,
  OnInit,
  inject,
  signal,
} from '@angular/core';
import { takeUntilDestroyed, toSignal } from '@angular/core/rxjs-interop';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { ActivatedRoute, RouterLink } from '@angular/router';
import { Observable } from 'rxjs';
import { TranslocoPipe, TranslocoService } from '@jsverse/transloco';
import { ButtonModule } from 'primeng/button';
import { InputTextModule } from 'primeng/inputtext';

import { Account, AccountsApi } from './accounts-api';

/**
 * The chart of accounts (ATB-16.1): the admin reads the standard catalog, adds sub-accounts,
 * renames accounts and switches them off. Accounts of the catalog are never deleted. The API
 * enforces the same rules and answers 403 to everyone but the admin.
 */
@Component({
  selector: 'app-accounts-page',
  imports: [ReactiveFormsModule, RouterLink, TranslocoPipe, ButtonModule, InputTextModule],
  templateUrl: './accounts-page.html',
  styleUrl: './accounts-page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class AccountsPage implements OnInit {
  private readonly api = inject(AccountsApi);
  private readonly transloco = inject(TranslocoService);
  private readonly destroyRef = inject(DestroyRef);
  private readonly projectId = Number(inject(ActivatedRoute).snapshot.paramMap.get('id'));
  /** The interface language, so catalog accounts show their English label in English. */
  private readonly lang = toSignal(this.transloco.langChanges$, {
    initialValue: this.transloco.getActiveLang(),
  });

  protected readonly accounts = signal<Account[] | null>(null);
  protected readonly failed = signal(false);
  protected readonly busy = signal(false);
  protected readonly error = signal<string | null>(null);
  /** The account being edited, and the one asking to be deleted. */
  protected readonly editing = signal<number | null>(null);
  protected readonly deleting = signal<number | null>(null);
  protected readonly homeLink = ['/projects', this.projectId];
  protected readonly mappingLink = ['/projects', this.projectId, 'accounts', 'mapping'];

  private readonly fb = inject(FormBuilder).nonNullable;
  protected readonly addForm = this.fb.group({
    code: ['', [Validators.required, Validators.pattern(/^[1-6]\d{3,9}$/)]],
    name: ['', [Validators.required, Validators.maxLength(120)]],
    name_en: ['', [Validators.maxLength(120)]],
    parent_id: [''],
  });
  protected readonly editForm = this.fb.group({
    name: ['', [Validators.required, Validators.maxLength(120)]],
    name_en: ['', [Validators.maxLength(120)]],
  });

  ngOnInit(): void {
    this.reload();
  }

  /** The name to show: the English label in English when there is one, the Spanish name else. */
  protected label(account: Account): string {
    return this.lang() === 'en' && account.name_en ? account.name_en : account.name;
  }

  /** How deep an account sits in the tree, for the indentation (a code has no fixed length). */
  protected depth(account: Account): number {
    let depth = 0;
    let parent = account.parent_id;
    const all = this.accounts() ?? [];
    while (parent !== null) {
      depth++;
      parent = all.find((a) => a.id === parent)?.parent_id ?? null;
    }
    return depth;
  }

  protected add(): void {
    if (this.addForm.invalid || this.busy()) {
      this.addForm.markAllAsTouched();
      return;
    }
    const value = this.addForm.getRawValue();
    this.run(
      this.api.create(this.projectId, {
        code: value.code.trim(),
        name: value.name.trim(),
        name_en: value.name_en.trim() || null,
        parent_id: value.parent_id === '' ? null : Number(value.parent_id),
      }),
      () => this.addForm.reset(),
    );
  }

  protected startEdit(account: Account): void {
    this.deleting.set(null);
    this.error.set(null);
    this.editForm.setValue({ name: account.name, name_en: account.name_en ?? '' });
    this.editing.set(account.id);
  }

  protected save(account: Account): void {
    if (this.editForm.invalid || this.busy()) {
      this.editForm.markAllAsTouched();
      return;
    }
    const value = this.editForm.getRawValue();
    this.run(
      this.api.update(this.projectId, account.id, {
        name: value.name.trim(),
        name_en: value.name_en.trim() || null,
        active: account.active,
      }),
      () => this.editing.set(null),
    );
  }

  /** Switches an account off or on again; its history stays. */
  protected toggle(account: Account): void {
    this.run(
      this.api.update(this.projectId, account.id, {
        name: account.name,
        name_en: account.name_en,
        active: !account.active,
      }),
      () => undefined,
    );
  }

  protected remove(account: Account): void {
    this.run(this.api.remove(this.projectId, account.id), () => this.deleting.set(null));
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
        this.error.set(reason ?? this.transloco.translate('accounts.error'));
      },
    });
  }

  private reload(): void {
    this.failed.set(false);
    this.api
      .list(this.projectId)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: (accounts) => this.accounts.set(accounts),
        error: () => this.failed.set(true),
      });
  }
}
