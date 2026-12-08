import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';

import { translocoTesting } from '../../../testing/transloco-testing';
import { ProjectPermissions } from '../../core/projects/project-permissions';
import { Packaging } from './products-api';
import { PackagingsPanel } from './packagings-panel';

const box: Packaging = { id: 1, name: 'Box', factor: '10.000', sale_price: null };
const pallet: Packaging = { id: 2, name: 'Pallet', factor: '500.000', sale_price: '9000.0000' };

describe('PackagingsPanel', () => {
  let fixture: ComponentFixture<PackagingsPanel>;
  let http: HttpTestingController;
  const root = () => fixture.nativeElement as HTMLElement;
  const type = (id: string, value: string) => {
    const input = root().querySelector(`#${id}`) as HTMLInputElement;
    input.value = value;
    input.dispatchEvent(new Event('input'));
  };
  const button = (text: string) =>
    [...root().querySelectorAll('button')].find((b) => b.textContent?.includes(text));

  function open(canEdit: boolean, initial: Packaging[] = [box, pallet]) {
    TestBed.configureTestingModule({
      imports: [PackagingsPanel, translocoTesting],
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
        { provide: ProjectPermissions, useValue: { can: () => canEdit } },
      ],
    });
    http = TestBed.inject(HttpTestingController);
    fixture = TestBed.createComponent(PackagingsPanel);
    fixture.componentRef.setInput('projectId', 4);
    fixture.componentRef.setInput('productId', 9);
    fixture.componentRef.setInput('unit', { name: 'Bottle', symbol: 'btl' });
    fixture.componentRef.setInput('initial', initial);
    fixture.detectChanges();
  }

  afterEach(() => http.verify());

  it('lists what each packaging holds and its price', () => {
    open(true);

    const rows = root().querySelectorAll('tbody tr');
    expect(rows.length).toBe(2);
    expect(rows[0].textContent).toContain('10.000 btl');
    expect(rows[0].textContent).toContain('Unit price × quantity');
    expect(rows[1].textContent).toContain('9000.0000');
  });

  it('offers no form or buttons to someone who cannot edit', () => {
    open(false);

    expect(root().querySelector('form')).toBeNull();
    expect(button('Remove')).toBeUndefined();
  });

  it('adds a packaging and keeps the list ordered by size', () => {
    open(true, [pallet]);

    type('pk-name', ' Box ');
    type('pk-factor', '10');
    (root().querySelector('button[type="submit"]') as HTMLButtonElement).click();

    const req = http.expectOne({ method: 'POST', url: 'api/projects/4/products/9/packagings' });
    expect(req.request.body).toEqual({ name: 'Box', factor: 10, sale_price: null });
    req.flush(box);
    fixture.detectChanges();

    const names = [...root().querySelectorAll('tbody th')].map((th) => th.textContent?.trim());
    expect(names).toEqual(['Box', 'Pallet']);
  });

  it('does not send a factor of one or less', () => {
    open(true, []);

    type('pk-name', 'Single');
    type('pk-factor', '1');
    (root().querySelector('button[type="submit"]') as HTMLButtonElement).click();

    http.expectNone({ method: 'POST', url: 'api/projects/4/products/9/packagings' });
  });

  it('edits a packaging', () => {
    open(true);

    button('Edit')?.click();
    fixture.detectChanges();
    expect((root().querySelector('#pk-name') as HTMLInputElement).value).toBe('Box');
    type('pk-factor', '12');
    (root().querySelector('button[type="submit"]') as HTMLButtonElement).click();

    const req = http.expectOne({ method: 'PATCH', url: 'api/projects/4/products/9/packagings/1' });
    expect(req.request.body).toEqual({ name: 'Box', factor: 12, sale_price: null });
    req.flush({ ...box, factor: '12.000' });
    fixture.detectChanges();

    expect(root().textContent).toContain('12.000 btl');
  });

  it('tells its parent when the packagings change', () => {
    open(true);
    const changed = vi.fn();
    fixture.componentInstance.changed.subscribe(changed);

    button('Remove')?.click();
    http.expectOne({ method: 'DELETE', url: 'api/projects/4/products/9/packagings/1' }).flush(null);

    expect(changed).toHaveBeenCalledTimes(1);
  });

  it('removes a packaging', () => {
    open(true);

    button('Remove')?.click();
    http.expectOne({ method: 'DELETE', url: 'api/projects/4/products/9/packagings/1' }).flush(null);
    fixture.detectChanges();

    expect(root().querySelectorAll('tbody tr').length).toBe(1);
  });

  it('shows why the server refused a packaging', () => {
    open(true, []);

    type('pk-name', 'Box');
    type('pk-factor', '10');
    (root().querySelector('button[type="submit"]') as HTMLButtonElement).click();
    http
      .expectOne({ method: 'POST', url: 'api/projects/4/products/9/packagings' })
      .flush(
        { errors: { name: ['The name has already been taken.'] } },
        { status: 422, statusText: 'x' },
      );
    fixture.detectChanges();

    expect(root().querySelector('[role="alert"]')?.textContent).toContain('already been taken');
  });
});
