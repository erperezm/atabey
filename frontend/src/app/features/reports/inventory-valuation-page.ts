import {
  ChangeDetectionStrategy,
  Component,
  DestroyRef,
  OnInit,
  inject,
  signal,
} from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { ActivatedRoute } from '@angular/router';
import { TranslocoPipe } from '@jsverse/transloco';

import { ExportLinks } from './export-links';
import { InventoryValuation, ReportsApi } from './reports-api';

/** The stock with its cost per warehouse, product, batch and location (ATB-12.2). */
@Component({
  selector: 'app-inventory-valuation-page',
  imports: [TranslocoPipe, ExportLinks],
  templateUrl: './inventory-valuation-page.html',
  styleUrl: './inventory-valuation-page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class InventoryValuationPage implements OnInit {
  private readonly api = inject(ReportsApi);
  private readonly destroyRef = inject(DestroyRef);
  private readonly projectId = Number(inject(ActivatedRoute).snapshot.paramMap.get('id'));

  protected readonly valuation = signal<InventoryValuation | null>(null);
  protected readonly failed = signal(false);
  protected readonly exportPath = `projects/${this.projectId}/reports/inventory-valuation`;

  ngOnInit(): void {
    this.api
      .inventoryValuation(this.projectId)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({ next: (v) => this.valuation.set(v), error: () => this.failed.set(true) });
  }
}
