import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';

import { translocoTesting } from '../../../../testing/transloco-testing';
import { AdminProject } from './projects-api';
import { ProjectsPage } from './projects-page';

const project = (over: Partial<AdminProject> = {}): AdminProject => ({
  id: 1,
  name: 'Cibao',
  description: null,
  tax_id: '101000001',
  address: null,
  base_currency: 'DOP',
  archived: false,
  members_count: 2,
  ...over,
});

describe('ProjectsPage', () => {
  let fixture: ComponentFixture<ProjectsPage>;
  let http: HttpTestingController;
  const root = () => fixture.nativeElement as HTMLElement;

  function open(list: AdminProject[] = [project()]) {
    TestBed.configureTestingModule({
      imports: [ProjectsPage, translocoTesting],
      providers: [provideHttpClient(), provideHttpClientTesting(), provideRouter([])],
    });
    http = TestBed.inject(HttpTestingController);
    fixture = TestBed.createComponent(ProjectsPage);
    fixture.detectChanges();
    http.expectOne('api/admin/projects').flush(list);
    fixture.detectChanges();
  }

  afterEach(() => http.verify());

  it('lists the projects with their data and an edit link', () => {
    open();

    expect(root().querySelector('tbody')?.textContent).toContain('Cibao');
    expect(root().querySelector('tbody')?.textContent).toContain('101000001');
    expect(root().querySelector('a[href="/admin/projects/1"]')).not.toBeNull();
    expect(root().querySelector('a[href="/admin/projects/new"]')).not.toBeNull();
  });

  it('says so when there are no projects', () => {
    open([]);

    expect(root().querySelector('table')).toBeNull();
    expect(root().querySelector('.hint')).not.toBeNull();
  });

  it('archives a project and reloads the list', () => {
    open();

    root().querySelector<HTMLButtonElement>('td.actions button')!.click();
    const archive = http.expectOne('api/admin/projects/1/archive');
    expect(archive.request.method).toBe('POST');
    archive.flush(project({ archived: true }));
    http.expectOne('api/admin/projects').flush([]);
  });

  it('restores an archived project', () => {
    open([project({ archived: true })]);
    expect(root().querySelector('.badge')).not.toBeNull();

    root().querySelector<HTMLButtonElement>('td.actions button')!.click();
    http.expectOne('api/admin/projects/1/restore').flush(project());
    http.expectOne('api/admin/projects').flush([project()]);
  });

  it('asks for archived projects when the box is ticked', () => {
    open();

    root().querySelector<HTMLInputElement>('.toggle input')!.click();

    http
      .expectOne((r) => r.params.get('include_archived') === '1')
      .flush([project({ archived: true })]);
  });

  it('shows an error when the list cannot be loaded', () => {
    TestBed.configureTestingModule({
      imports: [ProjectsPage, translocoTesting],
      providers: [provideHttpClient(), provideHttpClientTesting(), provideRouter([])],
    });
    http = TestBed.inject(HttpTestingController);
    fixture = TestBed.createComponent(ProjectsPage);
    fixture.detectChanges();

    http.expectOne('api/admin/projects').flush({}, { status: 500, statusText: 'Error' });
    fixture.detectChanges();

    expect(root().querySelector('[role="alert"]')).not.toBeNull();
  });
});
