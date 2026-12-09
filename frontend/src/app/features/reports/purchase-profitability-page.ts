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
import { ActivatedRoute } from '@angular/router';
import { TranslocoPipe } from '@jsverse/transloco';
import { InputTextModule } from 'primeng/inputtext';

import { PurchaseProfitability, ReportsApi } from './reports-api';
import { ExportLinks } from './export-links';

/** What each purchase (batch or container) invested, sold, earned, left and lost (ATB-12.1). */
@Component({
  selector: 'app-purchase-profitability-page',
  imports: [ReactiveFormsModule, TranslocoPipe, InputTextModule, ExportLinks],
  templateUrl: './purchase-profitability-page.html',
  styleUrl: './purchase-profitability-page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class PurchaseProfitabilityPage implements OnInit {
  private readonly api = inject(ReportsApi);
  private readonly destroyRef = inject(DestroyRef);
  private readonly projectId = Number(inject(ActivatedRoute).snapshot.paramMap.get('id'));

  protected readonly rows = signal<PurchaseProfitability[] | null>(null);
  protected readonly failed = signal(false);
  /** The filters of what is on screen, which the export links repeat. */
  protected readonly applied = signal<Record<string, string>>({});
  protected readonly exportPath = `projects/${this.projectId}/reports/purchase-profitability`;
  protected readonly range = inject(FormBuilder).nonNullable.group({ from: '', to: '' });

  ngOnInit(): void {
    this.load();
  }

  protected load(): void {
    this.failed.set(false);
    const { from, to } = this.range.getRawValue();
    this.applied.set({ from, to });
    this.api
      .purchaseProfitability(this.projectId, from, to)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({ next: (r) => this.rows.set(r.data), error: () => this.failed.set(true) });
  }

  /** A loss is shown in red. */
  protected losing(profit: string): boolean {
    return profit.startsWith('-');
  }
}
