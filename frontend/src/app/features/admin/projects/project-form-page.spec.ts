import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { ActivatedRoute, Router, convertToParamMap, provideRouter } from '@angular/router';
import { MessageService } from 'primeng/api';

import { translocoTesting } from '../../../../testing/transloco-testing';
import { ProjectFormPage } from './project-form-page';

describe('ProjectFormPage', () => {
  let fixture: ComponentFixture<ProjectFormPage>;
  let http: HttpTestingController;
  let router: Router;
  const root = () => fixture.nativeElement as HTMLElement;
  const field = (id: string) => root().querySelector(`#${id}`) as HTMLInputElement;

  function open(id: string | null = null) {
    TestBed.configureTestingModule({
      imports: [ProjectFormPage, translocoTesting],
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
        provideRouter([]),
        MessageService,
        {
          provide: ActivatedRoute,
          useValue: { snapshot: { paramMap: convertToParamMap(id ? { id } : {}) } },
        },
      ],
    });
    http = TestBed.inject(HttpTestingController);
    router = TestBed.inject(Router);
    vi.spyOn(router, 'navigateByUrl').mockResolvedValue(true);
    fixture = TestBed.createComponent(ProjectFormPage);
    fixture.detectChanges();
  }

  function type(id: string, value: string) {
    field(id).value = value;
    field(id).dispatchEvent(new Event('input'));
  }

  function submit() {
    root().querySelector('form')!.dispatchEvent(new Event('submit'));
    fixture.detectChanges();
  }

  afterEach(() => http.verify());

  it('creates a project and goes back to the list', () => {
    open();
    type('project-name', ' Abonos ');
    type('project-tax-id', '101-00000-1');

    submit();

    const request = http.expectOne('api/admin/projects');
    expect(request.request.method).toBe('POST');
    expect(request.request.body).toEqual({
      name: 'Abonos',
      description: null,
      tax_id: '101-00000-1',
      address: null,
      base_currency: 'DOP',
    });
    request.flush({});
    expect(router.navigateByUrl).toHaveBeenCalledWith('/admin/projects');
  });

  it('does not send a project without a name', () => {
    open();

    submit();

    http.expectNone('api/admin/projects');
  });

  it('loads the project to edit and saves the changes', () => {
    open('7');
    http.expectOne('api/admin/projects/7').flush({
      id: 7,
      name: 'Old',
      description: 'Desc',
      tax_id: '101000001',
      address: 'Street',
      base_currency: 'USD',
      archived: false,
      members_count: 0,
    });
    fixture.detectChanges();
    expect(field('project-name').value).toBe('Old');
    expect((field('project-currency') as unknown as HTMLSelectElement).value).toBe('USD');

    type('project-name', 'New');
    submit();

    const request = http.expectOne('api/admin/projects/7');
    expect(request.request.method).toBe('PATCH');
    expect((request.request.body as { name: string }).name).toBe('New');
    request.flush({});
  });

  it('shows what the server refused', () => {
    open();
    type('project-name', 'X');
    type('project-tax-id', '123');

    submit();
    http
      .expectOne('api/admin/projects')
      .flush(
        { errors: { tax_id: ['Enter a valid RNC.'] } },
        { status: 422, statusText: 'Invalid' },
      );
    fixture.detectChanges();

    expect(root().querySelector('[role="alert"]')?.textContent).toContain('Enter a valid RNC.');
    expect(router.navigateByUrl).not.toHaveBeenCalled();
  });

  it('says so when the project to edit cannot be loaded', () => {
    open('9');

    http.expectOne('api/admin/projects/9').flush({}, { status: 404, statusText: 'Not Found' });
    fixture.detectChanges();

    expect(root().querySelector('form')).toBeNull();
    expect(root().querySelector('[role="alert"]')).not.toBeNull();
  });
});
