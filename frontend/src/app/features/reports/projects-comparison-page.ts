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
import { TranslocoPipe } from '@jsverse/transloco';
import { InputTextModule } from 'primeng/inputtext';

import { ProjectComparison, ReportsApi } from './reports-api';
import { ExportLinks } from './export-links';

/** The projects of the user side by side (ATB-12.4). */
@Component({
  selector: 'app-projects-comparison-page',
  imports: [ReactiveFormsModule, TranslocoPipe, InputTextModule, ExportLinks],
  templateUrl: './projects-comparison-page.html',
  styleUrl: './projects-comparison-page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class ProjectsComparisonPage implements OnInit {
  private readonly api = inject(ReportsApi);
  private readonly destroyRef = inject(DestroyRef);

  protected readonly rows = signal<ProjectComparison[] | null>(null);
  protected readonly failed = signal(false);
  /** The filters of what is on screen, which the export links repeat. */
  protected readonly applied = signal<Record<string, string>>({});
  protected readonly exportPath = 'reports/projects-comparison';
  protected readonly range = inject(FormBuilder).nonNullable.group({ from: '', to: '' });

  ngOnInit(): void {
    this.load();
  }

  protected load(): void {
    this.failed.set(false);
    const { from, to } = this.range.getRawValue();
    this.applied.set({ from, to });
    this.api
      .projectsComparison(from, to)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({ next: (r) => this.rows.set(r.data), error: () => this.failed.set(true) });
  }

  /** A loss is shown in red. */
  protected losing(profit: string): boolean {
    return profit.startsWith('-');
  }
}
