import { TestBed } from '@angular/core/testing';
import { TranslocoService } from '@jsverse/transloco';

import { translocoTesting } from '../../../testing/transloco-testing';
import { Language } from './language';

describe('Language', () => {
  beforeEach(() => {
    localStorage.clear();
    TestBed.configureTestingModule({ imports: [translocoTesting] });
  });

  afterEach(() => localStorage.clear());

  it('starts in English', () => {
    expect(TestBed.inject(Language).current()).toBe('en');
    expect(TestBed.inject(TranslocoService).getActiveLang()).toBe('en');
  });

  it('switches the active language without reloading', () => {
    const language = TestBed.inject(Language);

    language.use('es');

    expect(language.current()).toBe('es');
    expect(TestBed.inject(TranslocoService).getActiveLang()).toBe('es');
    expect(TestBed.inject(TranslocoService).translate('home.welcome')).toBe('Bienvenido.');
  });

  it('remembers the choice and applies it on init', () => {
    TestBed.inject(Language).use('es');
    TestBed.resetTestingModule();
    TestBed.configureTestingModule({ imports: [translocoTesting] });

    const language = TestBed.inject(Language);
    language.init();

    expect(language.current()).toBe('es');
  });

  it('ignores an unknown stored language', () => {
    localStorage.setItem('atabey.lang', 'fr');
    const language = TestBed.inject(Language);

    language.init();

    expect(language.current()).toBe('en');
  });
});
