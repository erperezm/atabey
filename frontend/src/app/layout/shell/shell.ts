import {
  ChangeDetectionStrategy,
  Component,
  computed,
  effect,
  inject,
  signal,
} from '@angular/core';
import { toSignal } from '@angular/core/rxjs-interop';
import { TranslocoPipe } from '@jsverse/transloco';
import { NavigationEnd, Router, RouterLink, RouterOutlet } from '@angular/router';
import { filter, map } from 'rxjs';
import { ToastModule } from 'primeng/toast';

import { Session } from '../../core/auth/session';
import {
  PROFILE_ITEM,
  ResolvedSection,
  activeLink,
  visibleSections,
} from '../../core/navigation/navigation';
import { MenuState } from '../../core/navigation/menu-state';
import { ActiveProject } from '../../core/projects/active-project';
import { ProjectPermissions } from '../../core/projects/project-permissions';
import { Language } from '../../core/i18n/language';
import { isLang } from '../../core/i18n/i18n.config';
import { LanguageSwitcher } from '../language-switcher/language-switcher';
import { ProjectSelector } from '../project-selector/project-selector';
import { RateBanner } from '../rate-banner/rate-banner';

/**
 * Application frame: top bar, side menu grouped by sections and the content area where
 * routed screens render. On wide screens the menu is fixed on the left and can shrink to icons;
 * on narrow screens it is hidden and opens as an overlay (ATB-0.18).
 */
@Component({
  selector: 'app-shell',
  imports: [
    RateBanner,
    RouterOutlet,
    RouterLink,
    ToastModule,
    TranslocoPipe,
    LanguageSwitcher,
    ProjectSelector,
  ],
  templateUrl: './shell.html',
  styleUrl: './shell.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class Shell {
  private readonly session = inject(Session);
  private readonly permissions = inject(ProjectPermissions);
  private readonly activeProject = inject(ActiveProject);
  private readonly router = inject(Router);
  protected readonly state = inject(MenuState);
  protected readonly profile = PROFILE_ITEM;

  /** The address, as a signal, so the menu can light up the open screen. */
  protected readonly url = toSignal(
    this.router.events.pipe(
      filter((event) => event instanceof NavigationEnd),
      map((event) => event.urlAfterRedirects),
    ),
    { initialValue: this.router.url },
  );

  private readonly language = inject(Language);

  protected readonly user = this.session.user;

  constructor() {
    // The language saved in the profile follows the person to any device (ATB-1.2).
    effect(() => {
      const saved = this.user()?.language;
      if (isLang(saved) && saved !== this.language.current()) {
        this.language.use(saved);
      }
    });
  }

  /** The sections and links this user may see in the active project. */
  protected readonly sections = computed(() =>
    visibleSections({
      projectId: this.activeProject.project()?.id ?? null,
      can: (permission) => this.permissions.can(permission),
      permissions: this.permissions.all(),
      isPlatformAdmin: this.user()?.is_platform_admin === true,
    }),
  );

  /** The link of the open screen, for the highlight. */
  protected readonly current = computed(() => activeLink(this.url(), this.sections()));

  /** A section is open unless folded, and always while it holds the open screen. */
  protected isOpen(section: ResolvedSection): boolean {
    return !this.state.isCollapsed(section.id) || this.holdsCurrent(section);
  }

  protected holdsCurrent(section: ResolvedSection): boolean {
    return section.items.some((item) => item.link === this.current());
  }

  protected readonly menuOpen = signal(false);

  protected toggleMenu(): void {
    this.menuOpen.update((open) => !open);
  }

  protected closeMenu(): void {
    this.menuOpen.set(false);
  }

  protected logout(): void {
    this.closeMenu();
    this.session.logout().subscribe({ error: () => undefined });
  }
}
