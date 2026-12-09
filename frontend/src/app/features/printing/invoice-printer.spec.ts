import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';

import { translocoTesting } from '../../../testing/transloco-testing';
import { InvoicePrinter } from './invoice-printer';
import { Printer } from './printers-api';

const printer = (over: Partial<Printer>): Printer => ({
  id: 1,
  alias: 'Counter',
  format: 'ticket',
  online: true,
  is_default: false,
  ...over,
});

describe('InvoicePrinter', () => {
  let fixture: ComponentFixture<InvoicePrinter>;
  let http: HttpTestingController;
  const root = () => fixture.nativeElement as HTMLElement;
  const button = (text: string) =>
    Array.from(root().querySelectorAll('button')).find((b) => b.textContent?.includes(text)) as
      HTMLButtonElement | undefined;

  const open = (list: Printer[]) => {
    fixture = TestBed.createComponent(InvoicePrinter);
    fixture.componentRef.setInput('projectId', 4);
    fixture.componentRef.setInput('saleId', 5);
    fixture.detectChanges();
    http.expectOne('api/projects/4/printers').flush(list);
    fixture.detectChanges();
  };

  beforeEach(() => {
    TestBed.configureTestingModule({
      imports: [InvoicePrinter, translocoTesting],
      providers: [provideHttpClient(), provideHttpClientTesting()],
    });
    http = TestBed.inject(HttpTestingController);
  });

  afterEach(() => http.verify());

  it('says there is no printer yet', () => {
    open([]);
    expect(root().textContent).toContain('No printer is paired yet');
    expect(button('Send to printer')).toBeUndefined();
  });

  it('lists each printer with its paper and whether it is online, the default chosen', () => {
    open([
      printer({ id: 1, alias: 'Counter' }),
      printer({ id: 2, alias: 'Office', format: 'letter', online: false, is_default: true }),
    ]);

    const text = root().textContent!.replace(/\s+/g, ' ');
    expect(text).toContain('Counter · 80 mm ticket · online');
    expect(text).toContain('Office · Letter · offline · default');
    expect((root().querySelector('select') as HTMLSelectElement).value).toBe('2');
  });

  it('sends the invoice to the chosen printer', () => {
    open([printer({ id: 1 }), printer({ id: 2, alias: 'Office', is_default: true })]);
    const select = root().querySelector('select') as HTMLSelectElement;
    select.value = '1';
    select.dispatchEvent(new Event('change'));
    fixture.detectChanges();
    button('Send to printer')!.click();

    const req = http.expectOne({ method: 'POST', url: 'api/projects/4/sales/5/print-jobs' });
    expect(req.request.body).toEqual({ print_agent_id: 1 });
    req.flush({ id: 9, print_agent_id: 1, status: 'pending' });
    fixture.detectChanges();
    expect(root().textContent).toContain('Sent to the printer.');
  });

  it('makes the chosen printer the default', () => {
    open([printer({ id: 1 }), printer({ id: 2, alias: 'Office', is_default: true })]);
    const select = root().querySelector('select') as HTMLSelectElement;
    select.value = '1';
    select.dispatchEvent(new Event('change'));
    fixture.detectChanges();
    button('Make my default')!.click();

    const req = http.expectOne({ method: 'PUT', url: 'api/projects/4/printers/default' });
    expect(req.request.body).toEqual({ print_agent_id: 1 });
    req.flush({ print_agent_id: 1 });
    fixture.detectChanges();

    expect(root().textContent).toContain('This is now your default printer.');
    expect(button('Make my default')).toBeUndefined();
  });

  it('shows what the server says when it cannot send', () => {
    open([printer({})]);
    button('Send to printer')!.click();
    http
      .expectOne({ method: 'POST', url: 'api/projects/4/sales/5/print-jobs' })
      .flush(
        { message: 'Choose a paired print agent.' },
        { status: 422, statusText: 'Unprocessable' },
      );
    fixture.detectChanges();

    expect(root().querySelector('[role=alert]')?.textContent).toContain(
      'Choose a paired print agent.',
    );
  });
});
