import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { ActivatedRoute, convertToParamMap, provideRouter } from '@angular/router';

import { translocoTesting } from '../../../testing/transloco-testing';
import { ProjectPermissions } from '../../core/projects/project-permissions';
import { Location } from './locations-api';
import { LocationsPage } from './locations-page';
import { Warehouse } from './warehouses-api';

const warehouses: Warehouse[] = [
  {
    id: 1,
    name: 'Main warehouse',
    description: null,
    is_default: true,
    active: true,
    is_mine: true,
  },
];

const locations: Location[] = [
  { id: 1, warehouse_id: 1, name: 'General', description: null, is_default: true, active: true },
  {
    id: 2,
    warehouse_id: 1,
    name: 'Annex',
    description: 'Behind the office',
    is_default: false,
    active: false,
  },
];

describe('LocationsPage', () => {
  let fixture: ComponentFixture<LocationsPage>;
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
      imports: [LocationsPage, translocoTesting],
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
    fixture = TestBed.createComponent(LocationsPage);
    fixture.detectChanges();
    http.expectOne('api/projects/4/warehouses').flush(warehouses);
    http.expectOne('api/projects/4/locations').flush(locations);
    fixture.detectChanges();
  }

  afterEach(() => http.verify());

  it('lists the locations with their status and offers no buttons to someone who cannot manage', () => {
    open([]);

    const rows = root().querySelectorAll('tbody tr');
    expect(rows[0].textContent).toContain('General');
    expect(rows[0].textContent).toContain('Main location');
    expect(rows[1].textContent).toContain('Behind the office');
    expect(rows[1].textContent).toContain('Inactive');
    expect(root().querySelector('#new-name')).toBeNull();
    expect(button('Edit')).toBeUndefined();
    expect(button('Delete')).toBeUndefined();
  });

  it('adds a location and reloads the list', () => {
    open(['locations.manage']);
    type('#new-name', '  Aisle 3 ');
    type('#new-description', '');
    button('Add location')!.click();

    const request = http.expectOne({ method: 'POST', url: 'api/projects/4/locations' });
    expect(request.request.body).toEqual({ warehouse_id: 1, name: 'Aisle 3', description: null });
    request.flush({
      id: 3,
      warehouse_id: 1,
      name: 'Aisle 3',
      description: null,
      is_default: false,
      active: true,
    });
    http.expectOne('api/projects/4/locations').flush([...locations]);
  });

  it('does not offer to delete the general location, but does to the others', () => {
    open(['locations.manage']);

    expect(root().querySelector('button[aria-label="Delete General"]')).toBeNull();
    expect(root().querySelector('button[aria-label="Edit General"]')).not.toBeNull();
    expect(root().querySelector('button[aria-label="Delete Annex"]')).not.toBeNull();
  });

  it('edits a location, including switching it on or off', () => {
    open(['locations.manage']);
    (root().querySelector('button[aria-label="Edit Annex"]') as HTMLButtonElement).click();
    fixture.detectChanges();
    const active = root().querySelector('input[type="checkbox"]') as HTMLInputElement;
    expect(active.checked).toBe(false);
    active.click();
    button('Save')!.click();

    const request = http.expectOne({ method: 'PATCH', url: 'api/projects/4/locations/2' });
    expect(request.request.body).toEqual({
      name: 'Annex',
      description: 'Behind the office',
      active: true,
    });
    request.flush({ ...locations[1], active: true });
    http.expectOne('api/projects/4/locations').flush(locations);
  });

  it('cannot switch the general location off from its form', () => {
    open(['locations.manage']);
    (root().querySelector('button[aria-label="Edit General"]') as HTMLButtonElement).click();
    fixture.detectChanges();

    expect(root().querySelector('input[type="checkbox"]')).toBeNull();
  });

  it('asks to confirm before deleting', () => {
    open(['locations.manage']);
    (root().querySelector('button[aria-label="Delete Annex"]') as HTMLButtonElement).click();
    fixture.detectChanges();
    button('Confirm delete')!.click();

    http.expectOne({ method: 'DELETE', url: 'api/projects/4/locations/2' }).flush(null, {
      status: 204,
      statusText: 'No Content',
    });
    http.expectOne('api/projects/4/locations').flush([locations[0]]);
    fixture.detectChanges();
    expect(root().querySelectorAll('tbody tr').length).toBe(1);
  });

  it('shows the reason the server gives when it refuses', () => {
    open(['locations.manage']);
    type('#new-name', 'Annex');
    button('Add location')!.click();
    http
      .expectOne({ method: 'POST', url: 'api/projects/4/locations' })
      .flush(
        { errors: { name: ['The name has already been taken.'] } },
        { status: 422, statusText: 'Unprocessable' },
      );
    fixture.detectChanges();

    expect(root().querySelector('[role="alert"]')?.textContent).toContain('already been taken');
  });

  it('says so when the list cannot be loaded', () => {
    TestBed.configureTestingModule({
      imports: [LocationsPage, translocoTesting],
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
        provideRouter([]),
        {
          provide: ActivatedRoute,
          useValue: { snapshot: { paramMap: convertToParamMap({ id: '4' }) } },
        },
        { provide: ProjectPermissions, useValue: { can: () => true } },
      ],
    });
    http = TestBed.inject(HttpTestingController);
    fixture = TestBed.createComponent(LocationsPage);
    fixture.detectChanges();
    http.expectOne('api/projects/4/warehouses').flush(warehouses);
    http
      .expectOne('api/projects/4/locations')
      .flush(null, { status: 500, statusText: 'Server Error' });
    fixture.detectChanges();

    expect(root().querySelector('[role="alert"]')?.textContent).toContain('could not be loaded');
  });
});
