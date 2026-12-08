import { HttpErrorResponse } from '@angular/common/http';
import {
  ChangeDetectionStrategy,
  Component,
  DestroyRef,
  computed,
  inject,
  signal,
} from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { ActivatedRoute, RouterLink } from '@angular/router';
import { TranslocoPipe, TranslocoService } from '@jsverse/transloco';

import { ImportApi, ImportReport } from './import-api';

/**
 * Imports the planilla of purchases, transfers and expenses (ATB-5.10). The admin first checks the
 * file: a simulation runs the whole import and saves nothing, and its report says what a real one
 * would create and what is wrong, sheet by sheet and row by row. Only a clean simulation of the
 * same file can be imported for real; the API answers 403 to everyone but the project's admin.
 */
@Component({
  selector: 'app-import-page',
  imports: [RouterLink, TranslocoPipe],
  templateUrl: './import-page.html',
  styleUrl: './import-page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class ImportPage {
  private readonly api = inject(ImportApi);
  private readonly transloco = inject(TranslocoService);
  private readonly destroyRef = inject(DestroyRef);
  private readonly projectId = Number(inject(ActivatedRoute).snapshot.paramMap.get('id'));

  protected readonly file = signal<File | null>(null);
  protected readonly report = signal<ImportReport | null>(null);
  protected readonly busy = signal(false);
  protected readonly error = signal<string | null>(null);
  protected readonly backLink = ['/projects', this.projectId, 'settings'];

  /** The kinds of record the report counts, in a fixed order, for its table. */
  protected readonly counts = computed(() => {
    const counts = this.report()?.counts ?? {};
    return ['suppliers', 'products', 'purchases', 'transfers', 'expenses']
      .filter((kind) => kind in counts)
      .map((kind) => ({ kind, ...counts[kind] }));
  });

  /** A real import is offered only after a simulation of this same file with no problems. */
  protected readonly canImport = computed(() => {
    const report = this.report();
    return report !== null && report.simulated && report.problems.length === 0;
  });

  protected choose(event: Event): void {
    const input = event.target as HTMLInputElement;
    this.file.set(input.files?.item(0) ?? null);
    // A report belongs to the file it was made for.
    this.report.set(null);
    this.error.set(null);
  }

  protected check(): void {
    this.run(true);
  }

  protected import(): void {
    this.run(false);
  }

  private run(simulate: boolean): void {
    const file = this.file();
    if (file === null || this.busy()) {
      return;
    }
    this.busy.set(true);
    this.error.set(null);
    this.api
      .run(this.projectId, file, simulate)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: (report) => {
          this.report.set(report);
          this.busy.set(false);
        },
        error: (e: HttpErrorResponse) => {
          this.error.set(e.error?.message ?? this.transloco.translate('import.failed'));
          this.busy.set(false);
        },
      });
  }
}
