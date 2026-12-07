import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { ActivatedRoute, convertToParamMap, provideRouter } from '@angular/router';
import { MessageService } from 'primeng/api';

import { translocoTesting } from '../../../testing/transloco-testing';
import { ProjectSettings } from './settings-api';
import { SettingsPage } from './settings-page';

const settings: ProjectSettings = {
  profit_method: 'margin',
  profit_percent: '30.00',
  itbis_rate: '18.00',
  prices_include_itbis: false,
  proration_method: 'quantity',
  expiry_warning_days: 30,
};

describe('SettingsPage', () => {
  let fixture: ComponentFixture<SettingsPage>;
  let http: HttpTestingController;
  const root = () => fixture.nativeElement as HTMLElement;
  const field = (id: string) => root().querySelector(`#${id}`) as HTMLInputElement;

  function open(
    answer: () => void = () => http.expectOne('api/projects/4/settings').flush(settings),
  ) {
    TestBed.configureTestingModule({
      imports: [SettingsPage, translocoTesting],
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
        provideRouter([]),
        MessageService,
        {
          provide: ActivatedRoute,
          useValue: { snapshot: { paramMap: convertToParamMap({ id: '4' }) } },
        },
      ],
    });
    http = TestBed.inject(HttpTestingController);
    fixture = TestBed.createComponent(SettingsPage);
    fixture.detectChanges();
    answer();
    fixture.detectChanges();
  }

  afterEach(() => http.verify());

  it('shows the current defaults', () => {
    open();

    expect(field('profit-percent').value).toBe('30');
    expect(field('itbis-rate').value).toBe('18');
    expect(field('expiry-days').value).toBe('30');
    expect((field('profit-method') as unknown as HTMLSelectElement).value).toBe('margin');
  });

  it('sends the changed values', () => {
    open();

    field('profit-percent').value = '45.5';
    field('profit-percent').dispatchEvent(new Event('input'));
    field('expiry-days').value = '60';
    field('expiry-days').dispatchEvent(new Event('input'));
    (root().querySelector('button[type="submit"]') as HTMLButtonElement).click();

    const req = http.expectOne({ method: 'PATCH', url: 'api/projects/4/settings' });
    expect(req.request.body).toMatchObject({ profit_percent: 45.5, expiry_warning_days: 60 });
    req.flush({ ...settings, profit_percent: '45.50', expiry_warning_days: 60 });
  });

  it('shows why the server refused a value', () => {
    open();

    (root().querySelector('button[type="submit"]') as HTMLButtonElement).click();
    http
      .expectOne('api/projects/4/settings')
      .flush(
        { errors: { profit_percent: ['The margin must be below 100%.'] } },
        { status: 422, statusText: 'x' },
      );
    fixture.detectChanges();

    expect(root().textContent).toContain('The margin must be below 100%.');
  });

  it('does not send an invalid form', () => {
    open();

    field('itbis-rate').value = '150';
    field('itbis-rate').dispatchEvent(new Event('input'));
    (root().querySelector('button[type="submit"]') as HTMLButtonElement).click();

    http.expectNone('api/projects/4/settings');
  });

  it('offers the backup download', () => {
    open();

    expect(root().querySelector('a[href="api/projects/4/backup"]')).not.toBeNull();
  });

  it('says so when the settings cannot be loaded', () => {
    open(() =>
      http.expectOne('api/projects/4/settings').flush('x', { status: 403, statusText: 'No' }),
    );

    expect(root().querySelector('[role="alert"]')).not.toBeNull();
  });
});
