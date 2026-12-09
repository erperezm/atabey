import { ChangeDetectionStrategy, Component, computed, inject, input } from '@angular/core';
import { TranslocoPipe } from '@jsverse/transloco';

import { ApiClient, QueryParams } from '../../core/http/api-client';

/**
 * Links that download a report as Excel or PDF with the filters it is showing (ATB-12.7). The
 * browser sends its session cookie with the request, so the server checks the permission as for
 * the screen; the files are made on the spot.
 */
@Component({
  selector: 'app-export-links',
  imports: [TranslocoPipe],
  template: `
    <p class="export">
      <span>{{ 'export.label' | transloco }}</span>
      <a [href]="excel()" download>{{ 'export.excel' | transloco }}</a>
      <a [href]="pdf()" download>{{ 'export.pdf' | transloco }}</a>
    </p>
  `,
  styles: `
    .export {
      display: flex;
      gap: 0.75rem;
      align-items: center;
      margin: 0 0 1rem;
    }
  `,
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class ExportLinks {
  private readonly api = inject(ApiClient);

  /** The API path of the report, e.g. `projects/4/reports/product-profitability`. */
  readonly path = input.required<string>();
  /** The filters the report is showing. Empty values are left out. */
  readonly query = input<QueryParams>({});

  protected readonly excel = computed(() => this.href('xlsx'));
  protected readonly pdf = computed(() => this.href('pdf'));

  private href(format: 'xlsx' | 'pdf'): string {
    const params = new URLSearchParams();
    const filters: QueryParams = { ...this.query(), format };
    for (const [key, value] of Object.entries(filters)) {
      if (value !== null && value !== undefined && value !== '') {
        params.set(key, String(value));
      }
    }
    return `${this.api.url(this.path())}?${params.toString()}`;
  }
}
