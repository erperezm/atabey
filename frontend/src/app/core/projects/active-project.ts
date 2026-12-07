import { Injectable, computed, inject, signal } from '@angular/core';
import { NavigationEnd, Router } from '@angular/router';
import { filter } from 'rxjs';

import { Session } from '../auth/session';

/** The project id in an address such as `/projects/12/members`, or null. */
export function projectIdFromUrl(url: string): number | null {
  const match = /^\/projects\/(\d+)(?:[/?#]|$)/.exec(url);
  return match ? Number(match[1]) : null;
}

/**
 * The project the person is working in (ATB-2.3).
 *
 * The address decides: everything a project owns lives under `/projects/:id`, so switching
 * projects is just going to another address, which rebuilds the screens and reloads their
 * data — nothing of the previous project stays on screen. On screens outside any project
 * (the profile, for example) the last project seen stays as the active one, starting with the
 * one the user worked in last time.
 */
@Injectable({ providedIn: 'root' })
export class ActiveProject {
  private readonly session = inject(Session);
  private readonly router = inject(Router);

  private readonly lastSeen = signal<number | null>(projectIdFromUrl(this.router.url));

  /** The active project among the ones the user belongs to, or null when there is none. */
  readonly project = computed(() => {
    const projects = this.session.user()?.projects ?? [];
    const wanted = this.lastSeen() ?? this.session.user()?.last_project_id ?? null;
    return projects.find((p) => p.id === wanted) ?? null;
  });

  constructor() {
    this.router.events
      .pipe(filter((event): event is NavigationEnd => event instanceof NavigationEnd))
      .subscribe((event) => {
        const id = projectIdFromUrl(event.urlAfterRedirects);
        if (id !== null) {
          this.lastSeen.set(id);
        }
      });
  }

  /** Switches to another project: its home screen, fresh. */
  switchTo(projectId: number): void {
    void this.router.navigateByUrl(`/projects/${projectId}`);
  }
}
