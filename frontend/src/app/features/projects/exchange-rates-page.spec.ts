import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { ActivatedRoute, convertToParamMap, provideRouter } from '@angular/router';
import { MessageService } from 'primeng/api';

import { translocoTesting } from '../../../testing/transloco-testing';
import { ProjectPermissions } from '../../core/projects/project-permissions';
import { ExchangeRates } from './exchange-rates-api';
import { ExchangeRatesPage } from './exchange-rates-page';

const missing: ExchangeRates = {
  today: { date: '2026-12-08', rate: null, missing: true },
  rates: [{ date: '2026-12-07', rate: '58.000000', set_by: 'Ana' }],
  changes: [
    {
      date: '2026-12-07',
      old_rate: null,
      new_rate: '58.000000',
      changed_by: 'Ana',
      changed_at: '2026-12-07T10:00:00-04:00',
    },
  ],
};

describe('ExchangeRatesPage', () => {
  let fixture: ComponentFixture<ExchangeRatesPage>;
  let http: HttpTestingController;
  const root = () => fixture.nativeElement as HTMLElement;

  function open(canSet: boolean, data: ExchangeRates = missing) {
    TestBed.configureTestingModule({
      imports: [ExchangeRatesPage, translocoTesting],
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
        provideRouter([]),
        MessageService,
        {
          provide: ActivatedRoute,
          useValue: { snapshot: { paramMap: convertToParamMap({ id: '4' }) } },
        },
        { provide: ProjectPermissions, useValue: { can: () => canSet } },
      ],
    });
    http = TestBed.inject(HttpTestingController);
    fixture = TestBed.createComponent(ExchangeRatesPage);
    fixture.detectChanges();
    http.expectOne('api/projects/4/exchange-rates').flush(data);
    fixture.detectChanges();
  }

  afterEach(() => http.verify());

  it('tells that today’s rate is missing and lists rates and history', () => {
    open(false);

    expect(root().textContent).toContain('Today’s rate has not been set yet.'.replace('’', "'"));
    expect(root().querySelectorAll('tbody tr').length).toBe(2);
    expect(root().textContent).toContain('58.000000');
  });

  it('hides the form from whoever may not set the rate', () => {
    open(false);

    expect(root().querySelector('#rate')).toBeNull();
  });

  it('sets today’s rate and refreshes the page', () => {
    open(true);

    const input = root().querySelector('#rate') as HTMLInputElement;
    input.value = '59.25';
    input.dispatchEvent(new Event('input'));
    (root().querySelector('button[type="submit"]') as HTMLButtonElement).click();

    const req = http.expectOne({ method: 'PUT', url: 'api/projects/4/exchange-rates/2026-12-08' });
    expect(req.request.body).toEqual({ rate: 59.25 });
    req.flush({ today: { date: '2026-12-08', rate: '59.250000', missing: false } });
    // The banner service re-reads the active project; with none, there is no request for it.
    http.expectOne('api/projects/4/exchange-rates').flush({
      ...missing,
      today: { date: '2026-12-08', rate: '59.250000', missing: false },
    });
    fixture.detectChanges();

    expect(root().textContent).toContain('59.250000');
  });

  it('does not send an empty rate', () => {
    open(true);

    (root().querySelector('button[type="submit"]') as HTMLButtonElement).click();

    http.expectNone('api/projects/4/exchange-rates/2026-12-08');
  });

  it('shows why the server refused', () => {
    open(true);

    const input = root().querySelector('#rate') as HTMLInputElement;
    input.value = '5';
    input.dispatchEvent(new Event('input'));
    (root().querySelector('button[type="submit"]') as HTMLButtonElement).click();
    http
      .expectOne('api/projects/4/exchange-rates/2026-12-08')
      .flush({ errors: { date: ['Not yet.'] } }, { status: 422, statusText: 'x' });
    fixture.detectChanges();

    expect(root().querySelector('[role="alert"]')?.textContent).toContain('Not yet.');
  });

  it('says so when the rates cannot be loaded', () => {
    TestBed.configureTestingModule({
      imports: [ExchangeRatesPage, translocoTesting],
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
        provideRouter([]),
        MessageService,
        {
          provide: ActivatedRoute,
          useValue: { snapshot: { paramMap: convertToParamMap({ id: '4' }) } },
        },
        { provide: ProjectPermissions, useValue: { can: () => false } },
      ],
    });
    http = TestBed.inject(HttpTestingController);
    fixture = TestBed.createComponent(ExchangeRatesPage);
    fixture.detectChanges();
    http.expectOne('api/projects/4/exchange-rates').flush('x', { status: 500, statusText: 'x' });
    fixture.detectChanges();

    expect(root().querySelector('[role="alert"]')).not.toBeNull();
  });
});
