import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';

import { translocoTesting } from '../../../testing/transloco-testing';
import { Session, UserProject } from '../../core/auth/session';
import { ActiveProject } from '../../core/projects/active-project';
import { ProjectSelector } from './project-selector';

describe('ProjectSelector', () => {
  async function render(projects: UserProject[], lastProject: number | null = null) {
    TestBed.configureTestingModule({
      imports: [ProjectSelector, translocoTesting],
      providers: [provideHttpClient(), provideHttpClientTesting(), provideRouter([])],
    });
    const restored = TestBed.inject(Session).restore();
    TestBed.inject(HttpTestingController).expectOne('api/user').flush({
      id: 1,
      name: 'Ana',
      email: 'ana@example.com',
      language: null,
      is_platform_admin: false,
      last_project_id: lastProject,
      projects,
    });
    await restored;
    const fixture = TestBed.createComponent(ProjectSelector);
    fixture.detectChanges();
    return { fixture, el: fixture.nativeElement as HTMLElement };
  }

  const two: UserProject[] = [
    { id: 1, name: 'Cibao', role: 'admin' },
    { id: 2, name: 'Norte', role: 'viewer' },
  ];

  it('shows nothing when the user has no project', async () => {
    const { el } = await render([]);

    expect(el.textContent?.trim()).toBe('');
  });

  it('shows the name of the only project without a choice', async () => {
    const { el } = await render([two[0]]);

    expect(el.querySelector('select')).toBeNull();
    expect(el.textContent).toContain('Cibao');
  });

  it('lists only the projects of the user with the active one selected', async () => {
    const { el } = await render(two, 2);

    const select = el.querySelector('select') as HTMLSelectElement;
    expect([...select.options].map((o) => o.textContent?.trim())).toEqual(['Cibao', 'Norte']);
    expect(select.value).toBe('2');
  });

  it('asks to choose when none is active yet', async () => {
    const { el } = await render(two, null);

    const select = el.querySelector('select') as HTMLSelectElement;
    expect(select.options[0].disabled).toBe(true);
  });

  it('switches project when another one is chosen', async () => {
    const { el } = await render(two, 1);
    const switchTo = vi
      .spyOn(TestBed.inject(ActiveProject), 'switchTo')
      .mockImplementation(() => undefined);
    const select = el.querySelector('select') as HTMLSelectElement;

    select.value = '2';
    select.dispatchEvent(new Event('change'));

    expect(switchTo).toHaveBeenCalledWith(2);
  });
});
