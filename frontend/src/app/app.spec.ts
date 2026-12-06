import { TestBed } from '@angular/core/testing';
import { Router, provideRouter } from '@angular/router';
import { MessageService } from 'primeng/api';

import { App } from './app';
import { translocoTesting } from '../testing/transloco-testing';
import { routes } from './app.routes';

describe('App', () => {
  it('renders the shell with the home screen', async () => {
    await TestBed.configureTestingModule({
      imports: [App, translocoTesting],
      providers: [provideRouter(routes), MessageService],
    }).compileComponents();

    const fixture = TestBed.createComponent(App);
    await TestBed.inject(Router).navigateByUrl('/');
    await fixture.whenStable();

    const el = fixture.nativeElement as HTMLElement;
    expect(el.querySelector('app-shell')).not.toBeNull();
    expect(el.querySelector('h1')?.textContent).toContain('Atabey Project Manager');
  });
});
