import { Injectable, computed, inject, signal } from '@angular/core';
import { toObservable, takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { catchError, distinctUntilChanged, map, of, switchMap, tap } from 'rxjs';

import { ApiClient } from '../http/api-client';
import { ActiveProject } from './active-project';

/** The part of `GET /api/projects/{id}` this service needs. */
interface ProjectAnswer {
  permissions: string[];
}

/**
 * What the signed-in user may do in the active project (ATB-2.4).
 *
 * The server is the one that enforces permissions; this only lets the screens hide buttons and
 * links the user could not use anyway. The list is fetched again whenever the active project
 * changes, and is empty (nothing allowed) while loading, on error, or without a project.
 */
@Injectable({ providedIn: 'root' })
export class ProjectPermissions {
  private readonly api = inject(ApiClient);
  private readonly granted = signal<ReadonlySet<string>>(new Set());

  /** Permission names such as `products.create` or `cost.view`. */
  readonly all = computed(() => [...this.granted()]);

  constructor() {
    toObservable(inject(ActiveProject).project)
      .pipe(
        map((project) => project?.id ?? null),
        distinctUntilChanged(),
        // Forget the previous project's rights at once; switchMap drops its pending request.
        tap(() => this.granted.set(new Set())),
        switchMap((id) =>
          id === null
            ? of(null)
            : this.api.get<ProjectAnswer>(`projects/${id}`).pipe(catchError(() => of(null))),
        ),
        takeUntilDestroyed(),
      )
      .subscribe((answer) => this.granted.set(new Set(answer?.permissions ?? [])));
  }

  /** Whether the permission is granted. Reads a signal, so templates and computeds react. */
  can(permission: string): boolean {
    return this.granted().has(permission);
  }
}
