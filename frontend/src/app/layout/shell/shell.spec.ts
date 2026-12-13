import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { MessageService } from 'primeng/api';

import { translocoTesting } from '../../../testing/transloco-testing';
import { CurrentUser, Session } from '../../core/auth/session';
import { Language } from '../../core/i18n/language';
import { Shell } from './shell';

describe('Shell', () => {
  beforeEach(async () => {
    localStorage.clear();
    await TestBed.configureTestingModule({
      imports: [Shell, translocoTesting],
      providers: [
        provideRouter([{ path: 'login', children: [] }]),
        provideHttpClient(),
        provideHttpClientTesting(),
        MessageService,
      ],
    }).compileComponents();
  });

  const person = (admin = false): CurrentUser => ({
    id: 1,
    name: 'Ana',
    email: 'ana@example.com',
    language: null,
    is_platform_admin: admin,
    last_project_id: null,
    projects: [],
  });

  /** Renders the shell with `user` signed in, or with nobody signed in. */
  function render(user: CurrentUser | null = person()) {
    const restored = TestBed.inject(Session).restore();
    const request = TestBed.inject(HttpTestingController).expectOne('api/user');
    if (user) {
      request.flush(user);
    } else {
      request.flush({}, { status: 401, statusText: 'Unauthorized' });
    }
    const fixture = TestBed.createComponent(Shell);
    return restored.then(() => {
      fixture.detectChanges();
      return { fixture, el: fixture.nativeElement as HTMLElement };
    });
  }

  it('renders the top bar, the side menu and the content area', async () => {
    const { el } = await render();

    expect(el.querySelector('header.topbar')).not.toBeNull();
    expect(el.querySelector('nav.side-menu')).not.toBeNull();
    expect(el.querySelector('main.content')).not.toBeNull();
  });

  it('starts with the side menu closed and opens it with the toggle button', async () => {
    const { fixture, el } = await render();
    const menu = el.querySelector('nav.side-menu') as HTMLElement;
    expect(menu.classList).not.toContain('open');

    (el.querySelector('.menu-toggle') as HTMLButtonElement).click();
    fixture.detectChanges();

    expect(menu.classList).toContain('open');
    expect(el.querySelector('.backdrop')).not.toBeNull();
  });

  it('closes the side menu when the backdrop is clicked', async () => {
    const { fixture, el } = await render();
    (el.querySelector('.menu-toggle') as HTMLButtonElement).click();
    fixture.detectChanges();

    (el.querySelector('.backdrop') as HTMLElement).click();
    fixture.detectChanges();

    expect((el.querySelector('nav.side-menu') as HTMLElement).classList).not.toContain('open');
  });

  it('translates the menu when the language changes', async () => {
    const { fixture, el } = await render();
    expect(el.querySelector('nav.side-menu')?.textContent).toContain('Home');

    TestBed.inject(Language).use('es');
    await fixture.whenStable();
    fixture.detectChanges();

    expect(el.querySelector('nav.side-menu')?.textContent).toContain('Inicio');
  });

  it('gives the menu button an accessible name and reflects its state', async () => {
    const { fixture, el } = await render();
    const toggle = el.querySelector('.menu-toggle') as HTMLButtonElement;

    expect(toggle.getAttribute('aria-label')).toBe('Toggle menu');
    expect(toggle.getAttribute('aria-expanded')).toBe('false');

    toggle.click();
    fixture.detectChanges();

    expect(toggle.getAttribute('aria-expanded')).toBe('true');
  });

  it('shows who is signed in and the error log entry to the platform admin only', async () => {
    const admin = (await render(person(true))).el;
    expect(admin.querySelector('.user')?.textContent).toContain('Ana');
    expect(admin.querySelector('nav.side-menu')?.textContent).toContain('Error log');
  });

  it('hides the error log entry from everyone else', async () => {
    const { el } = await render(person(false));
    expect(el.querySelector('nav.side-menu')?.textContent).not.toContain('Error log');
  });

  it('shows the profile at the foot and no project sections without a project', async () => {
    const { el } = await render();

    expect(el.querySelector('.foot a[href="/profile"]')).not.toBeNull();
    expect(el.querySelectorAll('nav.side-menu .section').length).toBe(1);
    expect(el.querySelector('nav.side-menu')?.textContent).not.toContain('Sales');
  });

  it('groups the platform admin screens in their own section', async () => {
    const { el } = await render(person(true));

    expect(el.querySelector('nav.side-menu')?.textContent).toContain('Platform');
    expect(el.querySelector('a[href="/admin/users"]')).not.toBeNull();
  });

  it('folds a section, remembers it and shrinks the menu to icons', async () => {
    const { fixture, el } = await render(person(true));
    const title = el.querySelector('.section-title') as HTMLButtonElement;
    const label = title.textContent?.trim() ?? '';
    expect(label).toContain('General');
    expect(el.querySelector('#section-general')).not.toBeNull();

    // The section holding the open screen cannot be folded; a platform section can.
    const platform = [...el.querySelectorAll('.section-title')].find((b) =>
      b.textContent?.includes('Platform'),
    ) as HTMLButtonElement;
    platform.click();
    fixture.detectChanges();
    expect(el.querySelector('#section-platform')).toBeNull();
    expect(platform.getAttribute('aria-expanded')).toBe('false');

    (el.querySelector('.rail-toggle') as HTMLButtonElement).click();
    fixture.detectChanges();
    expect((el.querySelector('nav.side-menu') as HTMLElement).classList).toContain('rail');
    expect((el.querySelector('main.content') as HTMLElement).classList).toContain('rail');
    expect(JSON.parse(localStorage.getItem('atabey.menu.1') ?? '{}')).toEqual({
      collapsed: ['platform'],
      rail: true,
    });
  });

  it('hides the menu and the user box while nobody is signed in', async () => {
    const { el } = await render(null);

    expect(el.querySelector('nav.side-menu')).toBeNull();
    expect(el.querySelector('.menu-toggle')).toBeNull();
    expect(el.querySelector('.logout')).toBeNull();
    expect(el.querySelector('main.content')).not.toBeNull();
  });

  it('signs out when the logout button is clicked', async () => {
    const { fixture, el } = await render();

    (el.querySelector('.logout') as HTMLButtonElement).click();
    TestBed.inject(HttpTestingController).expectOne('api/logout').flush(null, {
      status: 204,
      statusText: 'No Content',
    });
    fixture.detectChanges();

    expect(TestBed.inject(Session).user()).toBeNull();
    expect(el.querySelector('nav.side-menu')).toBeNull();
  });

  it('applies the language saved in the profile', async () => {
    localStorage.clear();
    const { fixture } = await render({ ...person(), language: 'es' });
    await fixture.whenStable();

    expect(TestBed.inject(Language).current()).toBe('es');
    localStorage.clear();
  });
});
