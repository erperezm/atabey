import { TestBed } from '@angular/core/testing';
import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { Router, provideRouter } from '@angular/router';
import { MessageService } from 'primeng/api';

import { App } from './app';
import { translocoTesting } from '../testing/transloco-testing';
import { routes } from './app.routes';

describe('App', () => {
  it('renders the shell with the home screen', async () => {
    await TestBed.configureTestingModule({
      imports: [App, translocoTesting],
      providers: [
        provideRouter(routes),
        provideHttpClient(),
        provideHttpClientTesting(),
        MessageService,
      ],
    }).compileComponents();

    const fixture = TestBed.createComponent(App);
    const navigation = TestBed.inject(Router).navigateByUrl('/');
    // The home screen is for signed-in users: the guard asks the API who is signed in.
    await new Promise((resolve) => setTimeout(resolve));
    TestBed.inject(HttpTestingController).expectOne('api/user').flush({
      id: 1,
      name: 'Ana',
      email: 'ana@example.com',
      language: null,
      is_platform_admin: false,
      last_project_id: null,
      projects: [],
    });
    await navigation;
    await fixture.whenStable();

    const el = fixture.nativeElement as HTMLElement;
    expect(el.querySelector('app-shell')).not.toBeNull();
    expect(el.querySelector('h1')?.textContent).toContain('Atabey Project Manager');
  });
});
