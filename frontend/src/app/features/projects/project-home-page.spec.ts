import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { ActivatedRoute, convertToParamMap, provideRouter } from '@angular/router';
import { BehaviorSubject } from 'rxjs';

import { translocoTesting } from '../../../testing/transloco-testing';
import { ProjectHomePage } from './project-home-page';

describe('ProjectHomePage', () => {
  let fixture: ComponentFixture<ProjectHomePage>;
  let http: HttpTestingController;
  let params: BehaviorSubject<ReturnType<typeof convertToParamMap>>;
  const root = () => fixture.nativeElement as HTMLElement;

  beforeEach(() => {
    params = new BehaviorSubject(convertToParamMap({ id: '1' }));
    TestBed.configureTestingModule({
      imports: [ProjectHomePage, translocoTesting],
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
        provideRouter([]),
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

  it('offers the members to the admin of the project only', () => {
    http.expectOne('api/projects/1').flush({
      id: 1,
      name: 'Cibao',
      role: 'admin',
      permissions: ['members.manage', 'settings.manage'],
    });
    fixture.detectChanges();

    expect(root().querySelector('a[href="/projects/1/members"]')).not.toBeNull();
    expect(root().querySelector('a[href="/projects/1/settings"]')).not.toBeNull();
  });

  it('does not offer the members to a viewer', () => {
    http
      .expectOne('api/projects/1')
      .flush({ id: 1, name: 'Cibao', role: 'viewer', permissions: [] });
    fixture.detectChanges();

    expect(root().querySelector('a[href="/projects/1/members"]')).toBeNull();
    expect(root().querySelector('a[href="/projects/1/settings"]')).toBeNull();
    // Everyone can read the rate.
    expect(root().querySelector('a[href="/projects/1/exchange-rates"]')).not.toBeNull();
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
});
