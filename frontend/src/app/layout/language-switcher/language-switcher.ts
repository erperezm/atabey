import { ChangeDetectionStrategy, Component, inject } from '@angular/core';
import { UpperCasePipe } from '@angular/common';
import { TranslocoPipe } from '@jsverse/transloco';

import { Session } from '../../core/auth/session';
import { AVAILABLE_LANGS, Lang } from '../../core/i18n/i18n.config';
import { Language } from '../../core/i18n/language';

/** Two-button language toggle for the top bar. */
@Component({
  selector: 'app-language-switcher',
  imports: [TranslocoPipe, UpperCasePipe],
  templateUrl: './language-switcher.html',
  styleUrl: './language-switcher.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class LanguageSwitcher {
  protected readonly language = inject(Language);
  private readonly session = inject(Session);
  protected readonly langs = AVAILABLE_LANGS;

  protected select(lang: Lang): void {
    this.language.use(lang);
    // Signed in: keep the choice in the profile so other devices follow it (ATB-1.2).
    if (this.session.user()) {
      this.session.updateProfile({ language: lang }).subscribe({ error: () => undefined });
    }
  }
}
