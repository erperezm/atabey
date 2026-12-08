import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { ActivatedRoute, convertToParamMap, provideRouter } from '@angular/router';

import { translocoTesting } from '../../../testing/transloco-testing';
import { ProjectPermissions } from '../../core/projects/project-permissions';
import { Warehouse } from './warehouses-api';
import { WarehousesPage } from './warehouses-page';

const warehouses: Warehouse[] = [
  {
    id: 1,
    name: 'Main warehouse',
    description: null,
    is_default: true,
    active: true,
    is_mine: true,
  },
  {
    id: 2,
    name: 'Annex',
    description: 'Behind the office',
    is_default: false,
    active: false,
    is_mine: false,
  },
  { id: 3, name: 'Depot', description: null, is_default: false, active: true, is_mine: false },
];

describe('WarehousesPage', () => {
  let fixture: ComponentFixture<WarehousesPage>;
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
      imports: [WarehousesPage, translocoTesting],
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
    fixture = TestBed.createComponent(WarehousesPage);
    fixture.detectChanges();
    http.expectOne('api/projects/4/warehouses').flush(warehouses);
    fixture.detectChanges();
  }

  afterEach(() => http.verify());

  it('lists the warehouses with their status and offers no buttons to someone who cannot manage', () => {
    open([]);

    const rows = root().querySelectorAll('tbody tr');
    expect(rows[0].textContent).toContain('Main warehouse');
    expect(rows[0].textContent).toContain('Main warehouse');
    expect(rows[1].textContent).toContain('Behind the office');
    expect(rows[1].textContent).toContain('Inactive');
    expect(root().querySelector('#new-name')).toBeNull();
    expect(button('Edit')).toBeUndefined();
    expect(button('Delete')).toBeUndefined();
  });

  it('adds a warehouse and reloads the list', () => {
    open(['warehouses.manage']);
    type('#new-name', '  Aisle 3 ');
    type('#new-description', '');
    button('Add warehouse')!.click();

    const request = http.expectOne({ method: 'POST', url: 'api/projects/4/warehouses' });
    expect(request.request.body).toEqual({ name: 'Aisle 3', description: null });
    request.flush({
      id: 3,
      name: 'Aisle 3',
      description: null,
      is_default: false,
      active: true,
      is_mine: false,
    });
    http.expectOne('api/projects/4/warehouses').flush([...warehouses]);
  });

  it('does not offer to delete the general warehouse, but does to the others', () => {
    open(['warehouses.manage']);

    expect(root().querySelector('button[aria-label="Delete Main warehouse"]')).toBeNull();
    expect(root().querySelector('button[aria-label="Edit Main warehouse"]')).not.toBeNull();
    expect(root().querySelector('button[aria-label="Delete Annex"]')).not.toBeNull();
  });

  it('edits a warehouse, including switching it on or off', () => {
    open(['warehouses.manage']);
    (root().querySelector('button[aria-label="Edit Annex"]') as HTMLButtonElement).click();
    fixture.detectChanges();
    const active = root().querySelector('input[type="checkbox"]') as HTMLInputElement;
    expect(active.checked).toBe(false);
    active.click();
    button('Save')!.click();

    const request = http.expectOne({ method: 'PATCH', url: 'api/projects/4/warehouses/2' });
    expect(request.request.body).toEqual({
      name: 'Annex',
      description: 'Behind the office',
      active: true,
    });
    request.flush({ ...warehouses[1], active: true });
    http.expectOne('api/projects/4/warehouses').flush(warehouses);
  });

  it('cannot switch the general warehouse off from its form', () => {
    open(['warehouses.manage']);
    (root().querySelector('button[aria-label="Edit Main warehouse"]') as HTMLButtonElement).click();
    fixture.detectChanges();

    expect(root().querySelector('input[type="checkbox"]')).toBeNull();
  });

  it('lets any member choose the warehouse they work in', () => {
    open([]);
    expect(root().textContent).toContain('You work here');
    expect(root().querySelector('button[aria-label="Work in Main warehouse"]')).toBeNull();
    // A switched-off warehouse cannot be chosen.
    expect(root().querySelector('button[aria-label="Work in Annex"]')).toBeNull();

    (root().querySelector('button[aria-label="Work in Depot"]') as HTMLButtonElement).click();

    http.expectOne({ method: 'PUT', url: 'api/projects/4/warehouses/mine' }).flush({});
    http.expectOne('api/projects/4/warehouses').flush(warehouses);
  });

  it('asks to confirm before deleting', () => {
    open(['warehouses.manage']);
    (root().querySelector('button[aria-label="Delete Annex"]') as HTMLButtonElement).click();
    fixture.detectChanges();
    button('Confirm delete')!.click();

    http.expectOne({ method: 'DELETE', url: 'api/projects/4/warehouses/2' }).flush(null, {
      status: 204,
      statusText: 'No Content',
    });
    http.expectOne('api/projects/4/warehouses').flush([warehouses[0]]);
    fixture.detectChanges();
    expect(root().querySelectorAll('tbody tr').length).toBe(1);
  });

  it('shows the reason the server gives when it refuses', () => {
    open(['warehouses.manage']);
    type('#new-name', 'Annex');
    button('Add warehouse')!.click();
    http
      .expectOne({ method: 'POST', url: 'api/projects/4/warehouses' })
      .flush(
        { errors: { name: ['The name has already been taken.'] } },
        { status: 422, statusText: 'Unprocessable' },
      );
    fixture.detectChanges();

    expect(root().querySelector('[role="alert"]')?.textContent).toContain('already been taken');
  });

  it('says so when the list cannot be loaded', () => {
    TestBed.configureTestingModule({
      imports: [WarehousesPage, translocoTesting],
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
    fixture = TestBed.createComponent(WarehousesPage);
    fixture.detectChanges();
    http
      .expectOne('api/projects/4/warehouses')
      .flush(null, { status: 500, statusText: 'Server Error' });
    fixture.detectChanges();

    expect(root().querySelector('[role="alert"]')?.textContent).toContain('could not be loaded');
  });
});
