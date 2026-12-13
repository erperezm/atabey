import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';

import { CurrentUser, Session } from '../auth/session';
import { MenuState } from './menu-state';

const person = (id: number): CurrentUser => ({
  id,
  name: 'Ana',
  email: 'ana@example.com',
  language: null,
  is_platform_admin: false,
  last_project_id: null,
  projects: [],
});

describe('MenuState', () => {
  beforeEach(() => {
    localStorage.clear();
    TestBed.configureTestingModule({
      providers: [provideHttpClient(), provideHttpClientTesting()],
    });
  });

  async function signIn(id: number): Promise<MenuState> {
    const restored = TestBed.inject(Session).restore();
    TestBed.inject(HttpTestingController).expectOne('api/user').flush(person(id));
    await restored;
    const state = TestBed.inject(MenuState);
    TestBed.tick();
    return state;
  }

  it('starts with every section open and the full-width menu', async () => {
    const state = await signIn(1);

    expect(state.isCollapsed('sales')).toBe(false);
    expect(state.rail()).toBe(false);
  });

  it('folds and unfolds a section and remembers it for that person', async () => {
    const state = await signIn(1);

    state.toggleSection('sales');
    expect(state.isCollapsed('sales')).toBe(true);
    expect(JSON.parse(localStorage.getItem('atabey.menu.1') ?? '{}').collapsed).toEqual(['sales']);

    state.toggleSection('sales');
    expect(state.isCollapsed('sales')).toBe(false);
  });

  it('restores what was saved on the next visit', async () => {
    localStorage.setItem('atabey.menu.1', JSON.stringify({ collapsed: ['reports'], rail: true }));

    const state = await signIn(1);

    expect(state.isCollapsed('reports')).toBe(true);
    expect(state.rail()).toBe(true);
  });

  it('keeps each person’s choices apart', async () => {
    localStorage.setItem('atabey.menu.2', JSON.stringify({ collapsed: ['reports'], rail: false }));

    const state = await signIn(1);

    expect(state.isCollapsed('reports')).toBe(false);
  });

  it('ignores damaged storage', async () => {
    localStorage.setItem('atabey.menu.1', '{not json');

    const state = await signIn(1);

    expect(state.isCollapsed('sales')).toBe(false);
    state.toggleRail();
    expect(state.rail()).toBe(true);
  });
});
