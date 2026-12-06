import { provideHttpClient, withInterceptors } from '@angular/common/http';
import {
  ApplicationConfig,
  inject,
  isDevMode,
  provideAppInitializer,
  provideBrowserGlobalErrorListeners,
} from '@angular/core';
import { provideTransloco } from '@jsverse/transloco';
import { provideTranslocoLocale } from '@jsverse/transloco-locale';
import { provideRouter } from '@angular/router';
import Aura from '@primeuix/themes/aura';
import { MessageService } from 'primeng/api';
import { providePrimeNG } from 'primeng/config';

import { routes } from './app.routes';
import { apiErrorInterceptor } from './core/http/api-error-interceptor';
import { credentialsInterceptor } from './core/http/credentials-interceptor';
import { languageInterceptor } from './core/http/language-interceptor';
import {
  AVAILABLE_LANGS,
  DEFAULT_LANG,
  LANG_TO_LOCALE,
  registerAppLocales,
} from './core/i18n/i18n.config';
import { Language } from './core/i18n/language';
import { TranslocoHttpLoader } from './core/i18n/transloco-http-loader';

export const appConfig: ApplicationConfig = {
  providers: [
    provideBrowserGlobalErrorListeners(),
    provideRouter(routes),
    // XSRF handling stays at Angular's defaults (XSRF-TOKEN cookie -> X-XSRF-TOKEN header),
    // which is exactly what Laravel Sanctum's SPA mode uses.
    provideHttpClient(
      withInterceptors([credentialsInterceptor, languageInterceptor, apiErrorInterceptor]),
    ),
    providePrimeNG({ theme: { preset: Aura } }),
    MessageService,
    provideTransloco({
      config: {
        availableLangs: [...AVAILABLE_LANGS],
        defaultLang: DEFAULT_LANG,
        fallbackLang: DEFAULT_LANG,
        reRenderOnLangChange: true,
        prodMode: !isDevMode(),
      },
      loader: TranslocoHttpLoader,
    }),
    // Numbers, currency and dates follow the active language (en-US / es-DO).
    provideTranslocoLocale({ langToLocaleMapping: LANG_TO_LOCALE }),
    provideAppInitializer(() => {
      registerAppLocales();
      inject(Language).init();
    }),
  ],
};
