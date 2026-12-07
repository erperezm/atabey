import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';

import { ProjectInput, ProjectsApi } from './projects-api';

describe('ProjectsApi', () => {
  let http: HttpTestingController;
  let api: ProjectsApi;
  const input: ProjectInput = {
    name: 'Cibao',
    description: null,
    tax_id: '101000001',
    address: null,
    base_currency: 'DOP',
  };

  beforeEach(() => {
    TestBed.configureTestingModule({
      providers: [provideHttpClient(), provideHttpClientTesting()],
    });
    http = TestBed.inject(HttpTestingController);
    api = TestBed.inject(ProjectsApi);
  });

  afterEach(() => http.verify());

  it('lists without archived projects unless asked', () => {
    api.list(false).subscribe();
    expect(http.expectOne('api/admin/projects').request.params.has('include_archived')).toBe(false);

    api.list(true).subscribe();
    http.expectOne(
      (r) => r.url === 'api/admin/projects' && r.params.get('include_archived') === '1',
    );
  });

  it('creates, edits, archives and restores', () => {
    api.create(input).subscribe();
    expect(http.expectOne('api/admin/projects').request.method).toBe('POST');

    api.update(3, input).subscribe();
    const update = http.expectOne('api/admin/projects/3');
    expect(update.request.method).toBe('PATCH');
    expect(update.request.body).toEqual(input);

    api.archive(3).subscribe();
    expect(http.expectOne('api/admin/projects/3/archive').request.method).toBe('POST');

    api.restore(3).subscribe();
    expect(http.expectOne('api/admin/projects/3/restore').request.method).toBe('POST');
  });
});
