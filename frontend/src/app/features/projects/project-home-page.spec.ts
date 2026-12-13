import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { ActivatedRoute, convertToParamMap, provideRouter } from '@angular/router';
import { BehaviorSubject } from 'rxjs';
import { signal } from '@angular/core';

import { translocoTesting } from '../../../testing/transloco-testing';
import { ExchangeRateStatus } from '../../core/projects/exchange-rate-status';
import { ProjectHomePage } from './project-home-page';

describe('ProjectHomePage', () => {
  let fixture: ComponentFixture<ProjectHomePage>;
  let http: HttpTestingController;
  const todayRate = signal<string | null>(null);
  const rateMissing = signal(false);
  let params: BehaviorSubject<ReturnType<typeof convertToParamMap>>;
  const root = () => fixture.nativeElement as HTMLElement;

  beforeEach(() => {
    todayRate.set(null);
    rateMissing.set(false);
    params = new BehaviorSubject(convertToParamMap({ id: '1' }));
    TestBed.configureTestingModule({
      imports: [ProjectHomePage, translocoTesting],
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
        provideRouter([]),
        { provide: ExchangeRateStatus, useValue: { rate: todayRate, missing: rateMissing } },
        { provide: ActivatedRoute, useValue: { paramMap: params } },
      ],
    });
    http = TestBed.inject(HttpTestingController);
    fixture = TestBed.createComponent(ProjectHomePage);
    fixture.detectChanges();
  });

  afterEach(() => http.verify());

  it('shows the project name and the role of the user in it', () => {
    http
      .expectOne('api/projects/1')
      .flush({ id: 1, name: 'Cibao', role: 'operator', permissions: [] });
    fixture.detectChanges();

    expect(root().querySelector('h1')?.textContent).toBe('Cibao');
    expect(root().textContent).toContain('Operator');
  });

  it('lists no links to screens: the side menu has them', () => {
    http.expectOne('api/projects/1').flush({
      id: 1,
      name: 'Cibao',
      role: 'admin',
      permissions: ['members.manage', 'settings.manage', 'sales.view'],
    });
    fixture.detectChanges();

    expect(root().querySelector('a[href="/projects/1/members"]')).toBeNull();
    expect(root().querySelector('a[href="/projects/1/sales"]')).toBeNull();
  });

  it('shows today’s rate, linking to where it is set', () => {
    todayRate.set('58.500000');
    http
      .expectOne('api/projects/1')
      .flush({ id: 1, name: 'Cibao', role: 'viewer', permissions: [] });
    fixture.detectChanges();

    const link = root().querySelector('a[href="/projects/1/exchange-rates"]');
    expect(link?.textContent).toContain('Today’s USD rate: 58.500000'.replace('’', "'"));
  });

  it('says when today’s rate is not set yet', () => {
    rateMissing.set(true);
    http
      .expectOne('api/projects/1')
      .flush({ id: 1, name: 'Cibao', role: 'viewer', permissions: [] });
    fixture.detectChanges();

    expect(root().textContent).toContain('is not set yet');
  });

  it('drops the old project at once and never shows its late answer in the new one', () => {
    const first = http.expectOne('api/projects/1');

    params.next(convertToParamMap({ id: '2' }));
    fixture.detectChanges();
    expect(root().querySelector('h1')).toBeNull();
    expect(first.cancelled).toBe(true);

    http
      .expectOne('api/projects/2')
      .flush({ id: 2, name: 'Norte', role: 'viewer', permissions: [] });
    fixture.detectChanges();
    expect(root().querySelector('h1')?.textContent).toBe('Norte');
  });

  it('says so when the project cannot be opened', () => {
    http.expectOne('api/projects/1').flush({}, { status: 403, statusText: 'Forbidden' });
    fixture.detectChanges();

    expect(root().querySelector('[role="alert"]')).not.toBeNull();
  });

  it('shows the expiry indicator only when something is expired or about to be', () => {
    http
      .expectOne('api/projects/1')
      .flush({ id: 1, name: 'Cibao', role: 'viewer', permissions: ['stock.view'] });
    http
      .expectOne('api/projects/1/stock/expiry')
      .flush({ warning_days: 30, expired_count: 2, expiring_count: 3, data: [] });
    fixture.detectChanges();

    expect(root().textContent).toContain('2 expired and 3 expiring soon');
    expect(root().querySelector('a[href="/projects/1/stock/expiry"]')).not.toBeNull();
  });

  it('shows no indicator when nothing is about to expire', () => {
    http
      .expectOne('api/projects/1')
      .flush({ id: 1, name: 'Cibao', role: 'viewer', permissions: ['stock.view'] });
    http
      .expectOne('api/projects/1/stock/expiry')
      .flush({ warning_days: 30, expired_count: 0, expiring_count: 0, data: [] });
    fixture.detectChanges();

    expect(root().querySelector('a[href="/projects/1/stock/expiry"]')).toBeNull();
  });
});
