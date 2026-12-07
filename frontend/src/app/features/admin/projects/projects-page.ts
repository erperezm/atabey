import {
  ChangeDetectionStrategy,
  Component,
  DestroyRef,
  OnInit,
  inject,
  signal,
} from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { RouterLink } from '@angular/router';
import { TranslocoPipe } from '@jsverse/transloco';
import { ButtonModule } from 'primeng/button';

import { AdminProject, ProjectsApi } from './projects-api';

/**
 * Projects list for the platform administrator (ATB-2.1): create, edit, archive and restore.
 * Archived projects are hidden unless the admin asks for them.
 */
@Component({
  selector: 'app-projects-page',
  imports: [RouterLink, TranslocoPipe, ButtonModule],
  templateUrl: './projects-page.html',
  styleUrl: './projects-page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class ProjectsPage implements OnInit {
  private readonly api = inject(ProjectsApi);
  private readonly destroyRef = inject(DestroyRef);

  protected readonly projects = signal<AdminProject[] | null>(null);
  protected readonly showArchived = signal(false);
  protected readonly failed = signal(false);

  ngOnInit(): void {
    this.reload();
  }

  protected toggleArchived(): void {
    this.showArchived.update((shown) => !shown);
    this.reload();
  }

  protected archive(project: AdminProject): void {
    this.api
      .archive(project.id)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe(() => this.reload());
  }

  protected restore(project: AdminProject): void {
    this.api
      .restore(project.id)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe(() => this.reload());
  }

  protected reload(): void {
    this.failed.set(false);
    this.api
      .list(this.showArchived())
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: (projects) => this.projects.set(projects),
        error: () => this.failed.set(true),
      });
  }
}
