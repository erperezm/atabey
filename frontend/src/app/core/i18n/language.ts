import { Injectable, inject, signal } from '@angular/core';
import { TranslocoService } from '@jsverse/transloco';

import { DEFAULT_LANG, Lang, isLang } from './i18n.config';

const STORAGE_KEY = 'atabey.lang';

/**
 * Keeps track of the UI language and switches it without reloading the page.
 *
 * The choice is remembered in the browser. Once users exist (ATB-1.x) the preferred language
 * will be stored per user and applied through {@link Language.use} after login.
 */
@Injectable({ providedIn: 'root' })
export class Language {
  private readonly transloco = inject(TranslocoService);

  private readonly currentLang = signal<Lang>(DEFAULT_LANG);

  /** Active language. */
  readonly current = this.currentLang.asReadonly();

  /** Applies the remembered language, if any. Called once at startup. */
  init(): void {
    const stored = this.read();
    if (stored) {
      this.use(stored);
    }
  }

  use(lang: Lang): void {
    this.transloco.setActiveLang(lang);
    this.currentLang.set(lang);
    this.write(lang);
  }

  private read(): Lang | null {
    try {
      const value = localStorage.getItem(STORAGE_KEY);
      return isLang(value) ? value : null;
    } catch {
      return null; // Storage can be unavailable (private mode); the default language applies.
    }
  }

  private write(lang: Lang): void {
    try {
      localStorage.setItem(STORAGE_KEY, lang);
    } catch {
      // Not being able to remember the choice is not worth failing the switch.
    }
  }
}
