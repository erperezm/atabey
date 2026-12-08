import { HttpErrorResponse } from '@angular/common/http';
import {
  ChangeDetectionStrategy,
  Component,
  DestroyRef,
  OnInit,
  computed,
  inject,
  signal,
} from '@angular/core';
import { takeUntilDestroyed, toSignal } from '@angular/core/rxjs-interop';
import { ActivatedRoute, RouterLink } from '@angular/router';
import { forkJoin } from 'rxjs';
import { TranslocoPipe, TranslocoService } from '@jsverse/transloco';

import { Account, AccountsApi } from './accounts-api';
import { AccountMapping, AccountMappingsApi, MappingOperation } from './account-mappings-api';

/** The order the parts of the books appear in. */
const OPERATIONS: MappingOperation[] = [
  'sales',
  'purchases',
  'stock',
  'expenses',
  'money',
  'other',
];

/**
 * Which account does each job of the books (ATB-16.2). The admin points a job at another account of
 * the right type; the API refuses switched-off accounts and answers 403 to everyone but the admin.
 */
@Component({
  selector: 'app-account-mappings-page',
  imports: [RouterLink, TranslocoPipe],
  templateUrl: './account-mappings-page.html',
  styleUrl: './account-mappings-page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class AccountMappingsPage implements OnInit {
  private readonly accountsApi = inject(AccountsApi);
  private readonly api = inject(AccountMappingsApi);
  private readonly transloco = inject(TranslocoService);
  private readonly destroyRef = inject(DestroyRef);
  private readonly projectId = Number(inject(ActivatedRoute).snapshot.paramMap.get('id'));
  private readonly lang = toSignal(this.transloco.langChanges$, {
    initialValue: this.transloco.getActiveLang(),
  });

  protected readonly accounts = signal<Account[]>([]);
  protected readonly mappings = signal<AccountMapping[] | null>(null);
  protected readonly failed = signal(false);
  protected readonly busy = signal(false);
  protected readonly error = signal<string | null>(null);
  protected readonly backLink = ['/projects', this.projectId, 'accounts'];

  /** The jobs grouped by the part of the books they belong to, in a fixed order. */
  protected readonly groups = computed(() =>
    OPERATIONS.map((operation) => ({
      operation,
      rows: (this.mappings() ?? []).filter((m) => m.operation === operation),
    })).filter((group) => group.rows.length > 0),
  );

  ngOnInit(): void {
    forkJoin([this.accountsApi.list(this.projectId), this.api.list(this.projectId)])
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: ([accounts, mappings]) => {
          this.accounts.set(accounts);
          this.mappings.set(mappings);
        },
        error: () => this.failed.set(true),
      });
  }

  /** The active accounts a job accepts, plus the one it has now even if it was switched off since. */
  protected choices(mapping: AccountMapping): Account[] {
    return this.accounts().filter(
      (a) => a.type === mapping.type && (a.active || a.id === mapping.account_id),
    );
  }

  protected label(account: Account): string {
    const name = this.lang() === 'en' && account.name_en ? account.name_en : account.name;
    return `${account.code} ${name}`;
  }

  protected choose(mapping: AccountMapping, event: Event): void {
    const accountId = Number((event.target as HTMLSelectElement).value);
    if (this.busy() || accountId === mapping.account_id) {
      return;
    }
    this.busy.set(true);
    this.error.set(null);
    this.api
      .set(this.projectId, mapping.role, accountId)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: (saved) => {
          this.busy.set(false);
          this.mappings.update((list) =>
            (list ?? []).map((m) => (m.role === saved.role ? saved : m)),
          );
        },
        error: (err: HttpErrorResponse) => {
          this.busy.set(false);
          const body = err.error as { message?: string } | null;
          this.error.set(body?.message ?? this.transloco.translate('accountMappings.error'));
          // Show the account the job really has again.
          this.mappings.update((list) => (list ?? []).map((m) => ({ ...m })));
        },
      });
  }
}
