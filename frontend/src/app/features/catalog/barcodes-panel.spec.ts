import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';

import { translocoTesting } from '../../../testing/transloco-testing';
import { ProjectPermissions } from '../../core/projects/project-permissions';
import { BarcodesPanel } from './barcodes-panel';
import { Barcode, Packaging } from './products-api';

const box: Packaging = { id: 1, name: 'Box', factor: '10.000', sale_price: null };
const barcodes: Barcode[] = [
  { id: 1, code: '4006381333931', packaging_id: null },
  { id: 2, code: '7461234567890', packaging_id: 1 },
];

describe('BarcodesPanel', () => {
  let fixture: ComponentFixture<BarcodesPanel>;
  let http: HttpTestingController;
  const root = () => fixture.nativeElement as HTMLElement;
  const button = (text: string) =>
    [...root().querySelectorAll('button')].find((b) => b.textContent?.includes(text));

  function open(canEdit: boolean, initial: Barcode[] = barcodes) {
    TestBed.configureTestingModule({
      imports: [BarcodesPanel, translocoTesting],
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
        { provide: ProjectPermissions, useValue: { can: () => canEdit } },
      ],
    });
    http = TestBed.inject(HttpTestingController);
    fixture = TestBed.createComponent(BarcodesPanel);
    fixture.componentRef.setInput('projectId', 4);
    fixture.componentRef.setInput('productId', 9);
    fixture.componentRef.setInput('unit', { name: 'Bottle', symbol: 'btl' });
    fixture.componentRef.setInput('packagings', [box]);
    fixture.componentRef.setInput('initial', initial);
    fixture.detectChanges();
  }

  const type = (value: string) => {
    const input = root().querySelector('#bc-code') as HTMLInputElement;
    input.value = value;
    input.dispatchEvent(new Event('input'));
  };

  afterEach(() => http.verify());

  it('says for each barcode whether it is the unit or a packaging', () => {
    open(true);

    const rows = root().querySelectorAll('tbody tr');
    expect(rows[0].textContent).toContain('4006381333931');
    expect(rows[0].textContent).toContain('Bottle');
    expect(rows[1].textContent).toContain('Box');
  });

  it('offers no form or buttons to someone who cannot edit', () => {
    open(false);

    expect(root().querySelector('form')).toBeNull();
    expect(button('Remove')).toBeUndefined();
  });

  it('adds a barcode to a packaging and tells the form', () => {
    open(true, []);
    const changed = vi.fn();
    fixture.componentInstance.changed.subscribe(changed);

    type(' 7461234567890 ');
    const select = root().querySelector('#bc-target') as HTMLSelectElement;
    select.value = select.options[1].value;
    select.dispatchEvent(new Event('change'));
    (root().querySelector('button[type="submit"]') as HTMLButtonElement).click();

    const req = http.expectOne({ method: 'POST', url: 'api/projects/4/products/9/barcodes' });
    expect(req.request.body).toEqual({ code: '7461234567890', packaging_id: 1 });
    req.flush(barcodes[1]);
    fixture.detectChanges();

    expect(root().querySelectorAll('tbody tr').length).toBe(1);
    expect(changed).toHaveBeenCalled();
    expect((root().querySelector('#bc-code') as HTMLInputElement).value).toBe('');
  });

  it('shows why the server refused a barcode', () => {
    open(true, []);

    type('4006381333930');
    (root().querySelector('button[type="submit"]') as HTMLButtonElement).click();
    http
      .expectOne({ method: 'POST', url: 'api/projects/4/products/9/barcodes' })
      .flush({ errors: { code: ['The barcode is not valid.'] } }, { status: 422, statusText: 'x' });
    fixture.detectChanges();

    expect(root().querySelector('[role="alert"]')?.textContent).toContain('not valid');
  });

  it('removes a barcode', () => {
    open(true);

    button('Remove')?.click();
    http.expectOne({ method: 'DELETE', url: 'api/projects/4/products/9/barcodes/1' }).flush(null);
    fixture.detectChanges();

    expect(root().querySelectorAll('tbody tr').length).toBe(1);
  });
});
