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

/** The projects of the user side by side (ATB-12.4). */
@Component({
  selector: 'app-projects-comparison-page',
  imports: [ReactiveFormsModule, TranslocoPipe, InputTextModule],
  templateUrl: './projects-comparison-page.html',
  styleUrl: './projects-comparison-page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class ProjectsComparisonPage implements OnInit {
  private readonly api = inject(ReportsApi);
  private readonly destroyRef = inject(DestroyRef);

  protected readonly rows = signal<ProjectComparison[] | null>(null);
  protected readonly failed = signal(false);
  protected readonly range = inject(FormBuilder).nonNullable.group({ from: '', to: '' });

  ngOnInit(): void {
    this.load();
  }

  protected load(): void {
    this.failed.set(false);
    const { from, to } = this.range.getRawValue();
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
