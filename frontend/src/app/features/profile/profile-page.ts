import { HttpErrorResponse } from '@angular/common/http';
import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { TranslocoPipe, TranslocoService } from '@jsverse/transloco';
import { ButtonModule } from 'primeng/button';
import { InputTextModule } from 'primeng/inputtext';

import { Session } from '../../core/auth/session';
import { AVAILABLE_LANGS, DEFAULT_LANG, Lang, isLang } from '../../core/i18n/i18n.config';
import { Language } from '../../core/i18n/language';
import { Notifier } from '../../core/notifications/notifier';
import { PasswordForm } from './password-form';

/**
 * "My profile" (ATB-1.2): the signed-in user edits their name and chooses the language.
 * The language is saved on the user, so it is applied on any device they sign in from.
 * The email is shown but cannot be changed here.
 */
@Component({
  selector: 'app-profile-page',
  imports: [ReactiveFormsModule, TranslocoPipe, ButtonModule, InputTextModule, PasswordForm],
  templateUrl: './profile-page.html',
  styleUrl: './profile-page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class ProfilePage {
  private readonly session = inject(Session);
  private readonly notifier = inject(Notifier);
  private readonly transloco = inject(TranslocoService);
  private readonly currentLanguage = inject(Language);

  protected readonly langs = AVAILABLE_LANGS;
  protected readonly email = this.session.user()?.email ?? '';
  protected readonly busy = signal(false);
  protected readonly error = signal<string | null>(null);

  protected readonly form = inject(FormBuilder).nonNullable.group({
    name: [this.session.user()?.name ?? '', [Validators.required, Validators.maxLength(255)]],
    language: [this.initialLanguage()],
  });

  protected submit(): void {
    if (this.form.invalid || this.busy()) {
      this.form.markAllAsTouched();
      return;
    }
    this.busy.set(true);
    this.error.set(null);
    const { name, language } = this.form.getRawValue();

    this.session.updateProfile({ name: name.trim(), language }).subscribe({
      next: () => {
        this.busy.set(false);
        // Switch now: the person chose it here, and the shell applies it from the profile too.
        this.currentLanguage.use(language);
        this.notifier.success(this.transloco.translate('profile.saved'));
      },
      error: (err: HttpErrorResponse) => {
        this.busy.set(false);
        this.error.set(this.messageFor(err));
      },
    });
  }

  /** The saved language, or the one in use when none was ever saved. */
  private initialLanguage(): Lang {
    const saved = this.session.user()?.language;
    return isLang(saved) ? saved : (this.currentLanguage.current() ?? DEFAULT_LANG);
  }

  private messageFor(err: HttpErrorResponse): string {
    const errors = (err.error as { errors?: Record<string, string[]> } | null)?.errors;
    const first = err.status === 422 ? Object.values(errors ?? {})[0]?.[0] : undefined;
    return first ?? this.transloco.translate('profile.error');
  }
}
