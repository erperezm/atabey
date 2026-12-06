import { TranslocoTestingModule } from '@jsverse/transloco';

import en from '../../public/i18n/en.json';
import es from '../../public/i18n/es.json';
import { AVAILABLE_LANGS, DEFAULT_LANG } from '../app/core/i18n/i18n.config';

/** Real translation files, loaded synchronously, for component and service tests. */
export const TRANSLATIONS = { en, es };

/** Import in a test module to get Transloco with the real `en` and `es` dictionaries. */
export const translocoTesting = TranslocoTestingModule.forRoot({
  langs: TRANSLATIONS,
  translocoConfig: {
    availableLangs: [...AVAILABLE_LANGS],
    defaultLang: DEFAULT_LANG,
    reRenderOnLangChange: true,
  },
  preloadLangs: true,
});
