import { registerLocaleData } from '@angular/common';
import localeEsDo from '@angular/common/locales/es-DO';

/** Languages the UI is translated into. English is the source language. */
export const AVAILABLE_LANGS = ['en', 'es'] as const;

export type Lang = (typeof AVAILABLE_LANGS)[number];

export const DEFAULT_LANG: Lang = 'en';

/**
 * Locale used for numbers, currency and dates in each language: United States for English
 * and Dominican Republic for Spanish (RD$ formatting, dd/MM/yyyy dates).
 */
export const LANG_TO_LOCALE: Record<Lang, string> = {
  en: 'en-US',
  es: 'es-DO',
};

/**
 * Registers the Angular locale data that is not bundled by default. `en-US` ships with Angular;
 * `es-DO` must be registered before any Angular pipe formats a value with that locale.
 */
export function registerAppLocales(): void {
  registerLocaleData(localeEsDo, 'es-DO');
}

export function isLang(value: unknown): value is Lang {
  return AVAILABLE_LANGS.includes(value as Lang);
}
