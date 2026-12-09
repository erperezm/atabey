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

import { ProductProfitability, ReportsApi } from './reports-api';
import { ExportLinks } from './export-links';

/** What each product sold and earned in a period (ATB-12.3). */
@Component({
  selector: 'app-product-profitability-page',
  imports: [ReactiveFormsModule, TranslocoPipe, InputTextModule, ExportLinks],
  templateUrl: './product-profitability-page.html',
  styleUrl: './product-profitability-page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class ProductProfitabilityPage implements OnInit {
  private readonly api = inject(ReportsApi);
  private readonly destroyRef = inject(DestroyRef);
  private readonly projectId = Number(inject(ActivatedRoute).snapshot.paramMap.get('id'));

  protected readonly rows = signal<ProductProfitability[] | null>(null);
  protected readonly failed = signal(false);
  /** The filters of what is on screen, which the export links repeat. */
  protected readonly applied = signal<Record<string, string>>({});
  protected readonly exportPath = `projects/${this.projectId}/reports/product-profitability`;
  protected readonly range = inject(FormBuilder).nonNullable.group({ from: '', to: '' });

  ngOnInit(): void {
    this.load();
  }

  protected load(): void {
    this.failed.set(false);
    const { from, to } = this.range.getRawValue();
    this.applied.set({ from, to });
    this.api
      .productProfitability(this.projectId, from, to)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({ next: (r) => this.rows.set(r.data), error: () => this.failed.set(true) });
  }

  /** A loss is shown in red. */
  protected losing(profit: string): boolean {
    return profit.startsWith('-');
  }
}
