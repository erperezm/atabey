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
import { FormBuilder, ReactiveFormsModule } from '@angular/forms';
import { ActivatedRoute, RouterLink } from '@angular/router';
import { TranslocoPipe, TranslocoService } from '@jsverse/transloco';
import { InputTextModule } from 'primeng/inputtext';

import { ExportLinks } from '../reports/export-links';
import { Account, AccountsApi } from './accounts-api';
import {
  BalanceSheet,
  BookAccount,
  BooksApi,
  IncomeStatement,
  JournalPage,
  Ledger,
  Reconciliations,
  TrialBalance,
} from './books-api';

export type BookTab =
  'journal' | 'ledger' | 'trial-balance' | 'income-statement' | 'balance-sheet' | 'reconciliations';

/**
 * The books (ATB-16.7): the journal, the ledger of one account and the trial balance, for a date
 * range, each downloadable as Excel or PDF. Admin only; the API answers 403 to everyone else.
 */
@Component({
  selector: 'app-books-page',
  imports: [ReactiveFormsModule, RouterLink, TranslocoPipe, InputTextModule, ExportLinks],
  templateUrl: './books-page.html',
  styleUrl: './books-page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class BooksPage implements OnInit {
  private readonly api = inject(BooksApi);
  private readonly accountsApi = inject(AccountsApi);
  private readonly transloco = inject(TranslocoService);
  private readonly destroyRef = inject(DestroyRef);
  private readonly projectId = Number(inject(ActivatedRoute).snapshot.paramMap.get('id'));
  private readonly lang = toSignal(this.transloco.langChanges$, {
    initialValue: this.transloco.getActiveLang(),
  });

  protected readonly tabs: BookTab[] = [
    'journal',
    'ledger',
    'trial-balance',
    'income-statement',
    'balance-sheet',
    'reconciliations',
  ];
  protected readonly tab = signal<BookTab>('journal');
  protected readonly accounts = signal<Account[]>([]);
  protected readonly journal = signal<JournalPage | null>(null);
  protected readonly ledger = signal<Ledger | null>(null);
  protected readonly trial = signal<TrialBalance | null>(null);
  protected readonly income = signal<IncomeStatement | null>(null);
  protected readonly sheet = signal<BalanceSheet | null>(null);
  protected readonly checks = signal<Reconciliations | null>(null);
  protected readonly failed = signal(false);
  protected readonly page = signal(1);
  protected readonly homeLink = ['/projects', this.projectId];
  protected readonly filters = inject(FormBuilder).nonNullable.group({
    from: '',
    to: '',
    account_id: '',
  });
  /** The filters of what is on screen, which the download links repeat. */
  protected readonly applied = signal<Record<string, string>>({});
  protected readonly exportPath = computed(() => `projects/${this.projectId}/books/${this.tab()}`);
  protected readonly lastPage = computed(() => {
    const j = this.journal();
    return j ? Math.max(1, Math.ceil(j.total / j.per_page)) : 1;
  });

  ngOnInit(): void {
    this.accountsApi
      .list(this.projectId)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({ next: (all) => this.accounts.set(all) });
    this.load();
  }

  protected show(tab: BookTab): void {
    this.tab.set(tab);
    this.load();
  }

  /** Loads what the active tab shows, from the first page. */
  protected load(page = 1): void {
    this.failed.set(false);
    this.page.set(page);
    const { from, to, account_id } = this.filters.getRawValue();
    const tab = this.tab();
    if (tab === 'ledger' && !account_id) {
      this.ledger.set(null);
      return;
    }
    if (tab === 'reconciliations') {
      this.api
        .reconciliations(this.projectId)
        .pipe(takeUntilDestroyed(this.destroyRef))
        .subscribe({ next: (r) => this.checks.set(r), error: () => this.failed.set(true) });
      return;
    }
    this.applied.set(
      tab === 'ledger' ? { from, to, account_id } : tab === 'balance-sheet' ? { to } : { from, to },
    );
    const fail = () => this.failed.set(true);
    if (tab === 'journal') {
      this.api
        .journal(this.projectId, from, to, page)
        .pipe(takeUntilDestroyed(this.destroyRef))
        .subscribe({ next: (r) => this.journal.set(r), error: fail });
    } else if (tab === 'ledger') {
      this.api
        .ledger(this.projectId, Number(account_id), from, to)
        .pipe(takeUntilDestroyed(this.destroyRef))
        .subscribe({ next: (r) => this.ledger.set(r), error: fail });
    } else if (tab === 'income-statement') {
      this.api
        .incomeStatement(this.projectId, from, to)
        .pipe(takeUntilDestroyed(this.destroyRef))
        .subscribe({ next: (r) => this.income.set(r), error: fail });
    } else if (tab === 'balance-sheet') {
      this.api
        .balanceSheet(this.projectId, to)
        .pipe(takeUntilDestroyed(this.destroyRef))
        .subscribe({ next: (r) => this.sheet.set(r), error: fail });
    } else {
      this.api
        .trialBalance(this.projectId, from, to)
        .pipe(takeUntilDestroyed(this.destroyRef))
        .subscribe({ next: (r) => this.trial.set(r), error: fail });
    }
  }

  /** An account as people read it: code and name, in English when there is an English label. */
  protected label(account: BookAccount): string {
    return `${account.code} · ${this.lang() === 'en' && account.name_en ? account.name_en : account.name}`;
  }

  /** A loss or a credit balance in red. */
  protected negative(amount: string): boolean {
    return amount.startsWith('-');
  }
}
