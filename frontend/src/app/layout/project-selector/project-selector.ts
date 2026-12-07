import { ChangeDetectionStrategy, Component, inject } from '@angular/core';
import { TranslocoPipe } from '@jsverse/transloco';

import { Session } from '../../core/auth/session';
import { ActiveProject } from '../../core/projects/active-project';

/**
 * Project switch for the top bar (ATB-2.3). It lists only the projects where the user has a
 * role; the name of the active one is always visible, even when it is the only choice.
 */
@Component({
  selector: 'app-project-selector',
  imports: [TranslocoPipe],
  templateUrl: './project-selector.html',
  styleUrl: './project-selector.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class ProjectSelector {
  private readonly session = inject(Session);
  protected readonly active = inject(ActiveProject);

  protected readonly projects = () => this.session.user()?.projects ?? [];

  protected select(value: string): void {
    this.active.switchTo(Number(value));
  }
}
