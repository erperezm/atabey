import { ChangeDetectionStrategy, Component, DestroyRef, inject, signal } from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { ActivatedRoute, RouterLink } from '@angular/router';
import { TranslocoPipe } from '@jsverse/transloco';
import { catchError, map, of, switchMap, tap } from 'rxjs';

import { Session } from '../../core/auth/session';
import { ApiClient } from '../../core/http/api-client';

/** The project as `GET /api/projects/{id}` answers it. */
interface ProjectInfo {
  id: number;
  name: string;
  role: 'viewer' | 'operator' | 'admin';
  /** What the user may do here (ATB-2.4), e.g. `members.manage`. */
  permissions: string[];
}

/**
 * Start page of one project (ATB-2.3). Opening it also tells the server which project the user
 * works in, so the next sign-in opens this one. It follows the address: going from one project
 * to another cancels what was loading for the first, so nothing of it is ever shown in the second.
 */
@Component({
  selector: 'app-project-home-page',
  imports: [RouterLink, TranslocoPipe],
  template: `
    @if (failed()) {
      <p role="alert" class="error">{{ 'projectHome.error' | transloco }}</p>
    } @else if (project(); as current) {
      <h1>{{ current.name }}</h1>
      <p>
        {{
          'projectHome.role' | transloco: { role: ('members.roles.' + current.role | transloco) }
        }}
      </p>
      <p>
        <a [routerLink]="['/projects', current.id, 'exchange-rates']">{{
          'projects.exchangeRates' | transloco
        }}</a>
      </p>
      @if (current.permissions.includes('categories.view')) {
        <p>
          <a [routerLink]="['/projects', current.id, 'categories']">{{
            'projects.categories' | transloco
          }}</a>
        </p>
      }
      @if (current.permissions.includes('units.view')) {
        <p>
          <a [routerLink]="['/projects', current.id, 'units']">{{
            'projects.units' | transloco
          }}</a>
        </p>
      }
      @if (current.permissions.includes('products.view')) {
        <p>
          <a [routerLink]="['/projects', current.id, 'products']">{{
            'projects.products' | transloco
          }}</a>
        </p>
      }
      @if (current.permissions.includes('suppliers.view')) {
        <p>
          <a [routerLink]="['/projects', current.id, 'suppliers']">{{
            'projects.suppliers' | transloco
          }}</a>
        </p>
      }
      @if (current.permissions.includes('customers.view')) {
        <p>
          <a [routerLink]="['/projects', current.id, 'customers']">{{
            'projects.customers' | transloco
          }}</a>
        </p>
      }
      @if (current.permissions.includes('stock.view')) {
        <p>
          <a [routerLink]="['/projects', current.id, 'stock']">{{
            'projects.stock' | transloco
          }}</a>
        </p>
      }
      <p>
        <a [routerLink]="['/projects', current.id, 'warehouses']">{{
          'projects.warehouses' | transloco
        }}</a>
      </p>
      <p>
        <a [routerLink]="['/projects', current.id, 'locations']">{{
          'projects.locations' | transloco
        }}</a>
      </p>
      @if (current.permissions.includes('purchases.view')) {
        <p>
          <a [routerLink]="['/projects', current.id, 'purchases']">{{
            'projects.purchases' | transloco
          }}</a>
        </p>
      }
      @if (current.permissions.includes('expenses.view')) {
        <p>
          <a [routerLink]="['/projects', current.id, 'expenses']">{{
            'projects.expenses' | transloco
          }}</a>
        </p>
      }
      @if (current.permissions.includes('audit.view')) {
        <p>
          <a [routerLink]="['/projects', current.id, 'audit-log']">{{
            'projects.auditLog' | transloco
          }}</a>
        </p>
      }
      @if (current.permissions.includes('settings.manage') || isPlatformAdmin()) {
        <p>
          <a [routerLink]="['/projects', current.id, 'settings']">{{
            'projects.settings' | transloco
          }}</a>
        </p>
      }
      @if (current.permissions.includes('members.manage') || isPlatformAdmin()) {
        <p>
          <a [routerLink]="['/projects', current.id, 'members']">{{
            'projects.members' | transloco
          }}</a>
        </p>
      }
    }
  `,
  styles: '.error { color: var(--p-red-600); }',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class ProjectHomePage {
  private readonly api = inject(ApiClient);
  private readonly session = inject(Session);

  protected readonly project = signal<ProjectInfo | null>(null);
  protected readonly failed = signal(false);
  protected readonly isPlatformAdmin = () => this.session.user()?.is_platform_admin === true;

  constructor() {
    inject(ActivatedRoute)
      .paramMap.pipe(
        map((params) => Number(params.get('id'))),
        // A new project replaces the old one at once; switchMap drops the old request.
        tap(() => {
          this.project.set(null);
          this.failed.set(false);
        }),
        switchMap((id) =>
          this.api.get<ProjectInfo>(`projects/${id}`).pipe(
            catchError(() => {
              this.failed.set(true);
              return of(null);
            }),
          ),
        ),
        takeUntilDestroyed(inject(DestroyRef)),
      )
      .subscribe((project) => this.project.set(project));
  }
}
