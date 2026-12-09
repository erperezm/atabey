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

import { Granularity, ReportsApi, SalesByPeriod } from './reports-api';
import { ExportLinks } from './export-links';

/** Sales, cost and profit by day, week, month or year, against the period before (ATB-12.5). */
@Component({
  selector: 'app-sales-by-period-page',
  imports: [ReactiveFormsModule, TranslocoPipe, ExportLinks],
  templateUrl: './sales-by-period-page.html',
  styleUrl: './sales-by-period-page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class SalesByPeriodPage implements OnInit {
  private readonly api = inject(ReportsApi);
  private readonly destroyRef = inject(DestroyRef);
  private readonly projectId = Number(inject(ActivatedRoute).snapshot.paramMap.get('id'));

  protected readonly granularities: Granularity[] = ['day', 'week', 'month', 'year'];
  protected readonly presets = [
    'last_7_days',
    'last_30_days',
    'this_month',
    'last_month',
    'this_quarter',
    'this_year',
  ];
  protected readonly report = signal<SalesByPeriod | null>(null);
  protected readonly failed = signal(false);
  /** The filters of what is on screen, which the export links repeat. */
  protected readonly applied = signal<Record<string, string>>({});
  protected readonly exportPath = `projects/${this.projectId}/reports/sales-by-period`;
  protected readonly filters = inject(FormBuilder).nonNullable.group({
    preset: 'this_month',
    granularity: 'day' as Granularity,
  });

  ngOnInit(): void {
    this.load();
  }

  protected load(): void {
    this.failed.set(false);
    const { preset, granularity } = this.filters.getRawValue();
    this.applied.set({ preset, granularity });
    this.api
      .salesByPeriod(this.projectId, preset, granularity)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({ next: (r) => this.report.set(r), error: () => this.failed.set(true) });
  }

  /** A loss is shown in red. */
  protected losing(profit: string): boolean {
    return profit.startsWith('-');
  }

  /** How much the profit changed against the period before, in pesos with its sign. */
  protected change(report: SalesByPeriod): string {
    const diff =
      Math.round((Number(report.total.profit) - Number(report.previous.profit)) * 100) / 100;
    return (diff > 0 ? '+' : '') + diff.toFixed(2);
  }
}
