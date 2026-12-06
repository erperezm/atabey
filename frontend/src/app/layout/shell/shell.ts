import { ChangeDetectionStrategy, Component, signal } from '@angular/core';
import { RouterLink, RouterLinkActive, RouterOutlet } from '@angular/router';
import { ButtonModule } from 'primeng/button';
import { ToastModule } from 'primeng/toast';

/** One entry of the side menu. */
interface MenuItem {
  readonly label: string;
  readonly icon: string;
  readonly route: string;
}

/**
 * Application frame: top bar, collapsible side menu and the content area where routed
 * screens render. On narrow screens the menu is hidden and opens as an overlay.
 */
@Component({
  selector: 'app-shell',
  imports: [RouterOutlet, RouterLink, RouterLinkActive, ButtonModule, ToastModule],
  templateUrl: './shell.html',
  styleUrl: './shell.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class Shell {
  /** Entries are added by the stories that introduce each section. */
  protected readonly menu: readonly MenuItem[] = [
    { label: 'Home', icon: 'pi pi-home', route: '/' },
  ];

  protected readonly menuOpen = signal(false);

  protected toggleMenu(): void {
    this.menuOpen.update((open) => !open);
  }

  protected closeMenu(): void {
    this.menuOpen.set(false);
  }
}
