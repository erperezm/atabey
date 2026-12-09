import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';

import { ApiClient } from '../../core/http/api-client';

/** An account as the books show it. */
export interface BookAccount {
  id: number;
  code: string;
  name: string;
  name_en: string | null;
}

/** One entry of the journal with its lines (ATB-16.7). */
export interface BookEntry {
  id: number;
  entry_date: string;
  description: string;
  source_type: string;
  is_reversal: boolean;
  lines: { account: BookAccount; debit: string; credit: string }[];
}

export interface JournalPage {
  data: BookEntry[];
  total: number;
  page: number;
  per_page: number;
}

/** The movements of one account with the balance after each. */
export interface Ledger {
  account: BookAccount;
  opening: string;
  rows: {
    entry_id: number;
    entry_date: string;
    description: string;
    debit: string;
    credit: string;
    balance: string;
  }[];
  debit: string;
  credit: string;
  closing: string;
}

export interface TrialBalance {
  rows: {
    account: BookAccount;
    opening: string;
    debit: string;
    credit: string;
    debit_balance: string;
    credit_balance: string;
  }[];
  totals: { debit: string; credit: string; debit_balance: string; credit_balance: string };
  balanced: boolean;
}

/** A line of a financial statement: an account and its amount. */
export interface StatementLine {
  account: BookAccount;
  amount: string;
}

export interface IncomeStatement {
  sections: { income: StatementLine[]; cost: StatementLine[]; expense: StatementLine[] };
  totals: {
    income: string;
    cost: string;
    gross_profit: string;
    expense: string;
    net_profit: string;
  };
}

export interface BalanceSheet {
  as_of: string | null;
  sections: { asset: StatementLine[]; liability: StatementLine[]; equity: StatementLine[] };
  totals: {
    assets: string;
    liabilities: string;
    equity: string;
    result: string;
    liabilities_equity: string;
  };
  balanced: boolean;
}

/** What the books show in the control accounts against the lists kept outside them (ATB-16.9). */
export interface Reconciliations {
  as_of: string;
  rows: {
    control: 'receivable' | 'payable' | 'inventory';
    subledger: string;
    books: string;
    difference: string;
    matches: boolean;
  }[];
  matches: boolean;
}

/** The journal, the ledger and the trial balance of a project. */
@Injectable({ providedIn: 'root' })
export class BooksApi {
  private readonly api = inject(ApiClient);

  journal(projectId: number, from: string, to: string, page: number): Observable<JournalPage> {
    return this.api.get<JournalPage>(`projects/${projectId}/books/journal`, {
      from: from || undefined,
      to: to || undefined,
      page,
    });
  }

  ledger(projectId: number, accountId: number, from: string, to: string): Observable<Ledger> {
    return this.api.get<Ledger>(`projects/${projectId}/books/ledger`, {
      account_id: accountId,
      from: from || undefined,
      to: to || undefined,
    });
  }

  trialBalance(projectId: number, from: string, to: string): Observable<TrialBalance> {
    return this.api.get<TrialBalance>(`projects/${projectId}/books/trial-balance`, {
      from: from || undefined,
      to: to || undefined,
    });
  }

  incomeStatement(projectId: number, from: string, to: string): Observable<IncomeStatement> {
    return this.api.get<IncomeStatement>(`projects/${projectId}/books/income-statement`, {
      from: from || undefined,
      to: to || undefined,
    });
  }

  /** The balance sheet is as of one date: the "to" filter. */
  balanceSheet(projectId: number, to: string): Observable<BalanceSheet> {
    return this.api.get<BalanceSheet>(`projects/${projectId}/books/balance-sheet`, {
      to: to || undefined,
    });
  }

  reconciliations(projectId: number): Observable<Reconciliations> {
    return this.api.get<Reconciliations>(`projects/${projectId}/books/reconciliations`);
  }
}
