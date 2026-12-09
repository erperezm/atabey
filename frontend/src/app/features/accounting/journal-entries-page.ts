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
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { ActivatedRoute, RouterLink } from '@angular/router';
import { TranslocoPipe, TranslocoService } from '@jsverse/transloco';
import { ButtonModule } from 'primeng/button';
import { InputTextModule } from 'primeng/inputtext';
import { map, startWith } from 'rxjs';

import { Account, AccountsApi } from './accounts-api';
import { JournalApi, ManualEntry } from './journal-api';

/**
 * Manual entries of the books (ATB-16.4): salaries, loans, depreciation and the like. The admin
 * types the lines, the page shows whether debits and credits match, and the server refuses an
 * entry that does not balance. An entry is never edited; a wrong one is undone and typed again.
 */
@Component({
  selector: 'app-journal-entries-page',
  imports: [ReactiveFormsModule, RouterLink, TranslocoPipe, ButtonModule, InputTextModule],
  templateUrl: './journal-entries-page.html',
  styleUrl: './journal-entries-page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class JournalEntriesPage implements OnInit {
  private readonly accountsApi = inject(AccountsApi);
  private readonly api = inject(JournalApi);
  private readonly transloco = inject(TranslocoService);
  private readonly destroyRef = inject(DestroyRef);
  private readonly projectId = Number(inject(ActivatedRoute).snapshot.paramMap.get('id'));
  private readonly lang = toSignal(this.transloco.langChanges$, {
    initialValue: this.transloco.getActiveLang(),
  });

  protected readonly accounts = signal<Account[]>([]);
  protected readonly entries = signal<ManualEntry[] | null>(null);
  protected readonly failed = signal(false);
  protected readonly busy = signal(false);
  protected readonly error = signal<string | null>(null);
  protected readonly homeLink = ['/projects', this.projectId];

  private readonly fb = inject(FormBuilder).nonNullable;
  protected readonly form = this.fb.group({
    entry_date: [new Date().toISOString().slice(0, 10), Validators.required],
    description: ['', [Validators.required, Validators.maxLength(255)]],
    lines: this.fb.array([this.newLine(), this.newLine()]),
  });

  /** The totals of what is typed, in cents so the sum is exact. */
  private readonly typed = toSignal(
    this.form.controls.lines.valueChanges.pipe(
      startWith(null),
      map(() => this.form.controls.lines.getRawValue()),
    ),
    { initialValue: this.form.controls.lines.getRawValue() },
  );
  protected readonly totals = computed(() => {
    const cents = (value: string) => Math.round(Number(value || 0) * 100);
    const lines = this.typed();
    const debit = lines.reduce((sum, l) => sum + cents(l.debit), 0);
    const credit = lines.reduce((sum, l) => sum + cents(l.credit), 0);
    return {
      debit: (debit / 100).toFixed(2),
      credit: (credit / 100).toFixed(2),
      balanced: debit === credit && debit > 0,
    };
  });

  ngOnInit(): void {
    this.accountsApi
      .list(this.projectId)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({ next: (all) => this.accounts.set(all.filter((a) => a.active)) });
    this.reload();
  }

  private newLine() {
    return this.fb.group({
      account_id: ['', Validators.required],
      debit: [''],
      credit: [''],
    });
  }

  protected addLine(): void {
    this.form.controls.lines.push(this.newLine());
  }

  protected removeLine(index: number): void {
    if (this.form.controls.lines.length > 2) {
      this.form.controls.lines.removeAt(index);
    }
  }

  /** The name to show: the English label in English when there is one. */
  protected label(account: Account): string {
    return `${account.code} · ${this.lang() === 'en' && account.name_en ? account.name_en : account.name}`;
  }

  protected save(): void {
    if (this.form.invalid || !this.totals().balanced) {
      this.form.markAllAsTouched();
      return;
    }
    this.busy.set(true);
    this.error.set(null);
    const { entry_date, description, lines } = this.form.getRawValue();
    this.api
      .create(this.projectId, {
        entry_date,
        description,
        lines: lines.map((l) => ({
          account_id: Number(l.account_id),
          debit: l.debit || undefined,
          credit: l.credit || undefined,
        })),
      })
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: () => {
          this.busy.set(false);
          this.form.controls.description.reset('');
          this.form.controls.lines.clear();
          this.addLine();
          this.addLine();
          this.reload();
        },
        error: (e: HttpErrorResponse) => this.fail(e),
      });
  }

  protected reverse(entry: ManualEntry): void {
    this.busy.set(true);
    this.error.set(null);
    this.api
      .reverse(this.projectId, entry.id)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: () => {
          this.busy.set(false);
          this.reload();
        },
        error: (e: HttpErrorResponse) => this.fail(e),
      });
  }

  private reload(): void {
    this.failed.set(false);
    this.api
      .list(this.projectId)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({ next: (r) => this.entries.set(r.data), error: () => this.failed.set(true) });
  }

  /** Shows the first thing the server objected to, or a general message. */
  private fail(e: HttpErrorResponse): void {
    this.busy.set(false);
    const errors = (e.error as { errors?: Record<string, string[]> } | null)?.errors;
    const first = errors ? Object.values(errors)[0]?.[0] : undefined;
    this.error.set(first ?? this.transloco.translate('journal.saveError'));
  }
}
