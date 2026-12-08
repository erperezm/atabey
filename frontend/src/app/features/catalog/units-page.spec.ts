import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { ActivatedRoute, convertToParamMap, provideRouter } from '@angular/router';

import { translocoTesting } from '../../../testing/transloco-testing';
import { ProjectPermissions } from '../../core/projects/project-permissions';
import { UnitsPage } from './units-page';

const units = [
  { id: 1, name: 'Bag', symbol: 'bag' },
  { id: 2, name: 'Liter', symbol: 'L' },
];

describe('UnitsPage', () => {
  let fixture: ComponentFixture<UnitsPage>;
  let http: HttpTestingController;
  const root = () => fixture.nativeElement as HTMLElement;
  const button = (text: string) =>
    [...root().querySelectorAll('button')].find((b) => b.textContent?.includes(text));
  const type = (selector: string, value: string) => {
    const input = root().querySelector(selector) as HTMLInputElement;
    input.value = value;
    input.dispatchEvent(new Event('input'));
  };

  function open(allowed: string[]) {
    TestBed.configureTestingModule({
      imports: [UnitsPage, translocoTesting],
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
        provideRouter([]),
        {
          provide: ActivatedRoute,
          useValue: { snapshot: { paramMap: convertToParamMap({ id: '4' }) } },
        },
        { provide: ProjectPermissions, useValue: { can: (p: string) => allowed.includes(p) } },
      ],
    });
    http = TestBed.inject(HttpTestingController);
    fixture = TestBed.createComponent(UnitsPage);
    fixture.detectChanges();
    http.expectOne('api/projects/4/units').flush(units);
    fixture.detectChanges();
  }

  afterEach(() => http.verify());

  it('lists the units and offers no buttons to someone who can only read', () => {
    open(['units.view']);

    expect(root().textContent).toContain('Bag');
    expect(root().textContent).toContain('L');
    expect(root().querySelector('#new-name')).toBeNull();
    expect(button('Edit')).toBeUndefined();
    expect(button('Delete')).toBeUndefined();
  });

  it('adds a unit with its symbol and reloads the list', () => {
    open(['units.view', 'units.create']);

    type('#new-name', ' Gallon ');
    type('#new-symbol', 'gal');
    (root().querySelector('button[type="submit"]') as HTMLButtonElement).click();

    const req = http.expectOne({ method: 'POST', url: 'api/projects/4/units' });
    expect(req.request.body).toEqual({ name: 'Gallon', symbol: 'gal' });
    req.flush({ id: 3, name: 'Gallon', symbol: 'gal' });
    http
      .expectOne('api/projects/4/units')
      .flush([...units, { id: 3, name: 'Gallon', symbol: 'gal' }]);
    fixture.detectChanges();

    expect(root().textContent).toContain('Gallon');
  });

  it('does not send a unit without a symbol', () => {
    open(['units.view', 'units.create']);

    type('#new-name', 'Gallon');
    (root().querySelector('button[type="submit"]') as HTMLButtonElement).click();

    http.expectNone({ method: 'POST', url: 'api/projects/4/units' });
  });

  it('shows the reason when the symbol already exists', () => {
    open(['units.view', 'units.create']);

    type('#new-name', 'Litre');
    type('#new-symbol', 'L');
    (root().querySelector('button[type="submit"]') as HTMLButtonElement).click();
    http
      .expectOne({ method: 'POST', url: 'api/projects/4/units' })
      .flush(
        { errors: { symbol: ['The symbol has already been taken.'] } },
        { status: 422, statusText: 'x' },
      );
    fixture.detectChanges();

    expect(root().querySelector('[role="alert"]')?.textContent).toContain('already been taken');
  });

  it('edits a unit', () => {
    open(['units.view', 'units.update']);

    button('Edit')?.click();
    fixture.detectChanges();
    const inputs = root().querySelectorAll<HTMLInputElement>('tbody input');
    expect(inputs[0].value).toBe('Bag');
    expect(inputs[1].value).toBe('bag');
    inputs[0].value = 'Sack';
    inputs[0].dispatchEvent(new Event('input'));
    button('Save')?.click();

    const req = http.expectOne({ method: 'PATCH', url: 'api/projects/4/units/1' });
    expect(req.request.body).toEqual({ name: 'Sack', symbol: 'bag' });
    req.flush({ id: 1, name: 'Sack', symbol: 'bag' });
    http.expectOne('api/projects/4/units').flush(units);
  });

  it('asks for confirmation before deleting', () => {
    open(['units.view', 'units.delete']);

    button('Delete')?.click();
    fixture.detectChanges();
    http.expectNone({ method: 'DELETE', url: 'api/projects/4/units/1' });
    button('Confirm delete')?.click();

    http.expectOne({ method: 'DELETE', url: 'api/projects/4/units/1' }).flush(null);
    http.expectOne('api/projects/4/units').flush([units[1]]);
  });
});
