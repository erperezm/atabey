import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { MessageService } from 'primeng/api';

import { translocoTesting } from '../../../testing/transloco-testing';
import { Language } from '../../core/i18n/language';
import { Shell } from './shell';

describe('Shell', () => {
  beforeEach(async () => {
    await TestBed.configureTestingModule({
      imports: [Shell, translocoTesting],
      providers: [provideRouter([]), MessageService],
    }).compileComponents();
  });

  function render() {
    const fixture = TestBed.createComponent(Shell);
    fixture.detectChanges();
    return { fixture, el: fixture.nativeElement as HTMLElement };
  }

  it('renders the top bar, the side menu and the content area', () => {
    const { el } = render();

    expect(el.querySelector('header.topbar')).not.toBeNull();
    expect(el.querySelector('nav.side-menu')).not.toBeNull();
    expect(el.querySelector('main.content')).not.toBeNull();
  });

  it('starts with the side menu closed and opens it with the toggle button', () => {
    const { fixture, el } = render();
    const menu = el.querySelector('nav.side-menu') as HTMLElement;
    expect(menu.classList).not.toContain('open');

    (el.querySelector('.menu-toggle') as HTMLButtonElement).click();
    fixture.detectChanges();

    expect(menu.classList).toContain('open');
    expect(el.querySelector('.backdrop')).not.toBeNull();
  });

  it('closes the side menu when the backdrop is clicked', () => {
    const { fixture, el } = render();
    (el.querySelector('.menu-toggle') as HTMLButtonElement).click();
    fixture.detectChanges();

    (el.querySelector('.backdrop') as HTMLElement).click();
    fixture.detectChanges();

    expect((el.querySelector('nav.side-menu') as HTMLElement).classList).not.toContain('open');
  });

  it('translates the menu when the language changes', async () => {
    const { fixture, el } = render();
    expect(el.querySelector('nav.side-menu')?.textContent).toContain('Home');

    TestBed.inject(Language).use('es');
    await fixture.whenStable();
    fixture.detectChanges();

    expect(el.querySelector('nav.side-menu')?.textContent).toContain('Inicio');
  });

  it('gives the menu button an accessible name and reflects its state', () => {
    const { fixture, el } = render();
    const toggle = el.querySelector('.menu-toggle') as HTMLButtonElement;

    expect(toggle.getAttribute('aria-label')).toBe('Toggle menu');
    expect(toggle.getAttribute('aria-expanded')).toBe('false');

    toggle.click();
    fixture.detectChanges();

    expect(toggle.getAttribute('aria-expanded')).toBe('true');
  });
});
