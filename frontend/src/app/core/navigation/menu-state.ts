import { Injectable, computed, effect, inject, signal } from '@angular/core';

import { Session } from '../auth/session';

/** What is remembered of the menu for one person. */
interface Stored {
  /** Ids of the sections the person folded. */
  collapsed: string[];
  /** The desktop menu is reduced to icons. */
  rail: boolean;
}

const EMPTY: Stored = { collapsed: [], rail: false };

/** Whatever was saved, or the default when it is missing or damaged. */
function read(key: string): Stored {
  try {
    const parsed: unknown = JSON.parse(localStorage.getItem(key) ?? 'null');
    if (typeof parsed === 'object' && parsed !== null) {
      const { collapsed, rail } = parsed as Partial<Stored>;
      return {
        collapsed: Array.isArray(collapsed) ? collapsed.filter((id) => typeof id === 'string') : [],
        rail: rail === true,
      };
    }
  } catch {
    // Storage blocked or the text is not JSON: start fresh.
  }
  return EMPTY;
}

/**
 * Which menu sections are folded and whether the desktop menu is reduced to icons (ATB-0.18).
 * It is kept per person in this browser's local storage, so two people sharing a computer each
 * find the menu as they left it.
 */
@Injectable({ providedIn: 'root' })
export class MenuState {
  private readonly session = inject(Session);
  private readonly state = signal<Stored>(EMPTY);
  private readonly key = computed(() => {
    const id = this.session.user()?.id;
    return id === undefined ? null : `atabey.menu.${id}`;
  });

  /** Whether the desktop menu shows icons only. */
  readonly rail = computed(() => this.state().rail);

  constructor() {
    // Another person signing in on this browser gets their own choices.
    effect(() => {
      const key = this.key();
      this.state.set(key === null ? EMPTY : read(key));
    });
  }

  /** Whether the person folded this section. The active section is opened by the menu itself. */
  isCollapsed(id: string): boolean {
    return this.state().collapsed.includes(id);
  }

  toggleSection(id: string): void {
    this.save((s) => ({
      ...s,
      collapsed: s.collapsed.includes(id)
        ? s.collapsed.filter((c) => c !== id)
        : [...s.collapsed, id],
    }));
  }

  toggleRail(): void {
    this.save((s) => ({ ...s, rail: !s.rail }));
  }

  private save(change: (s: Stored) => Stored): void {
    const next = change(this.state());
    this.state.set(next);
    const key = this.key();
    if (key !== null) {
      try {
        localStorage.setItem(key, JSON.stringify(next));
      } catch {
        // Storage is full or blocked: the choice lasts until the page is closed.
      }
    }
  }
}
