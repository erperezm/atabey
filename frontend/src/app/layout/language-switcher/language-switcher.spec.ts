import { TestBed } from '@angular/core/testing';

import { translocoTesting } from '../../../testing/transloco-testing';
import { Language } from '../../core/i18n/language';
import { LanguageSwitcher } from './language-switcher';

describe('LanguageSwitcher', () => {
  beforeEach(async () => {
    localStorage.clear();
    await TestBed.configureTestingModule({
      imports: [LanguageSwitcher, translocoTesting],
    }).compileComponents();
  });

  afterEach(() => localStorage.clear());

  it('shows one button per language with English pressed by default', () => {
    const fixture = TestBed.createComponent(LanguageSwitcher);
    fixture.detectChanges();

    const buttons = [...(fixture.nativeElement as HTMLElement).querySelectorAll('button')];
    expect(buttons.map((b) => b.textContent?.trim())).toEqual(['EN', 'ES']);
    expect(buttons.map((b) => b.getAttribute('aria-pressed'))).toEqual(['true', 'false']);
  });

  it('switches the language when a button is clicked', () => {
    const fixture = TestBed.createComponent(LanguageSwitcher);
    fixture.detectChanges();

    const spanish = (fixture.nativeElement as HTMLElement).querySelectorAll('button')[1];
    spanish.click();
    fixture.detectChanges();

    expect(TestBed.inject(Language).current()).toBe('es');
    expect(spanish.getAttribute('aria-pressed')).toBe('true');
  });
});
