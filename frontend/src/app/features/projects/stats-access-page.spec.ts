import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { ActivatedRoute, convertToParamMap, provideRouter } from '@angular/router';
import { MessageService } from 'primeng/api';

import { translocoTesting } from '../../../testing/transloco-testing';
import { StatsAccess } from './stats-access-api';
import { StatsAccessPage } from './stats-access-page';

const access: StatsAccess = {
  categories: [
    'stats.sales.view',
    'stats.purchases.view',
    'stats.inventory.view',
    'stats.finance.view',
  ],
  members: [
    {
      user_id: 1,
      name: 'Ana',
      role: 'admin',
      from_role: [
        'stats.sales.view',
        'stats.purchases.view',
        'stats.inventory.view',
        'stats.finance.view',
      ],
      granted: [],
    },
    {
      user_id: 2,
      name: 'Luis',
      role: 'operator',
      from_role: ['stats.sales.view', 'stats.purchases.view', 'stats.inventory.view'],
      granted: [],
    },
  ],
};

describe('StatsAccessPage', () => {
  let fixture: ComponentFixture<StatsAccessPage>;
  let http: HttpTestingController;
  const root = () => fixture.nativeElement as HTMLElement;
  const box = (label: string) =>
    root().querySelector(`input[aria-label="${label}"]`) as HTMLInputElement;

  beforeEach(() => {
    TestBed.configureTestingModule({
      imports: [StatsAccessPage, translocoTesting],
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
    fixture = TestBed.createComponent(StatsAccessPage);
    fixture.detectChanges();
    http.expectOne('api/projects/4/stats-access').flush(access);
    fixture.detectChanges();
  });

  afterEach(() => http.verify());

  it('shows what each role gives, fixed, and what can be granted', () => {
    expect(box('Luis: Sales').checked).toBe(true);
    expect(box('Luis: Sales').disabled).toBe(true);
    expect(box('Luis: Finance').checked).toBe(false);
    expect(box('Luis: Finance').disabled).toBe(false);
    expect(box('Ana: Finance').disabled).toBe(true);
  });

  it('grants a category and shows it ticked', () => {
    box('Luis: Finance').click();

    const req = http.expectOne({ method: 'PUT', url: 'api/projects/4/stats-access/2' });
    expect(req.request.body).toEqual({ granted: ['stats.finance.view'] });
    req.flush({ granted: ['stats.finance.view'] });
    fixture.detectChanges();

    expect(box('Luis: Finance').checked).toBe(true);
  });

  it('takes a grant back', () => {
    box('Luis: Finance').click();
    http.expectOne('api/projects/4/stats-access/2').flush({ granted: ['stats.finance.view'] });
    fixture.detectChanges();

    box('Luis: Finance').click();
    const req = http.expectOne({ method: 'PUT', url: 'api/projects/4/stats-access/2' });
    expect(req.request.body).toEqual({ granted: [] });
    req.flush({ granted: [] });
    fixture.detectChanges();

    expect(box('Luis: Finance').checked).toBe(false);
  });
});
