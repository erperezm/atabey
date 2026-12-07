import { ChangeDetectionStrategy, Component, computed, inject, signal } from '@angular/core';
import { TranslocoPipe } from '@jsverse/transloco';
import { RouterLink, RouterLinkActive, RouterOutlet } from '@angular/router';
import { ToastModule } from 'primeng/toast';

import { Session } from '../../core/auth/session';
import { LanguageSwitcher } from '../language-switcher/language-switcher';

/** One entry of the side menu. */
interface MenuItem {
  /** Translation key of the label. */
  readonly labelKey: string;
  readonly icon: string;
  readonly route: string;
  /** Shown to the platform administrator only. */
  readonly platformAdminOnly?: boolean;
}

/**
 * Application frame: top bar, collapsible side menu and the content area where routed
 * screens render. On narrow screens the menu is hidden and opens as an overlay.
 */
@Component({
  selector: 'app-shell',
  imports: [
    RouterOutlet,
    RouterLink,
    RouterLinkActive,
    ToastModule,
    TranslocoPipe,
    LanguageSwitcher,
  ],
  templateUrl: './shell.html',
  styleUrl: './shell.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class Shell {
  /** Entries are added by the stories that introduce each section. */
  private readonly session = inject(Session);

  private readonly allItems: readonly MenuItem[] = [
    { labelKey: 'layout.menu.home', icon: 'pi pi-home', route: '/' },
    {
      labelKey: 'layout.menu.errorLog',
      icon: 'pi pi-exclamation-triangle',
      route: '/admin/error-log',
      platformAdminOnly: true,
    },
  ];

  protected readonly user = this.session.user;

  /** The entries this user may see. */
  protected readonly menu = computed(() =>
    this.allItems.filter((item) => !item.platformAdminOnly || this.user()?.is_platform_admin),
  );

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
