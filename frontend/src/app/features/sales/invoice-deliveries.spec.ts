import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';

import { translocoTesting } from '../../../testing/transloco-testing';
import { ProjectPermissions } from '../../core/projects/project-permissions';
import { Delivery } from './deliveries-api';
import { InvoiceDeliveries } from './invoice-deliveries';

const delivery = (over: Partial<Delivery> = {}): Delivery => ({
  id: 1,
  channel: 'email',
  recipient: 'ana@example.com',
  status: 'sent',
  attempts: 1,
  error: null,
  sent_at: '2026-12-08T10:00:00Z',
  created_at: '2026-12-08T09:59:00Z',
  ...over,
});

describe('InvoiceDeliveries', () => {
  let fixture: ComponentFixture<InvoiceDeliveries>;
  let http: HttpTestingController;
  let canSend = true;
  const root = () => fixture.nativeElement as HTMLElement;
  const url = 'api/projects/4/sales/5/deliveries';
  const button = (text: string) =>
    Array.from(root().querySelectorAll('button')).find((b) => b.textContent?.includes(text)) as
      HTMLButtonElement | undefined;

  const open = (list: Delivery[]) => {
    fixture = TestBed.createComponent(InvoiceDeliveries);
    fixture.componentRef.setInput('projectId', 4);
    fixture.componentRef.setInput('saleId', 5);
    fixture.detectChanges();
    http.expectOne(url).flush(list);
    fixture.detectChanges();
  };

  beforeEach(() => {
    canSend = true;
    TestBed.configureTestingModule({
      imports: [InvoiceDeliveries, translocoTesting],
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
        { provide: ProjectPermissions, useValue: { can: () => canSend } },
      ],
    });
    http = TestBed.inject(HttpTestingController);
  });

  afterEach(() => http.verify());

  it('lists each delivery with its channel, address and result', () => {
    open([delivery(), delivery({ id: 2, status: 'failed', error: 'Mailbox full' })]);

    expect(root().textContent).toContain('ana@example.com');
    expect(root().textContent).toContain('Sent');
    expect(root().textContent).toContain('Failed');
    expect(root().textContent).toContain('Mailbox full');
  });

  it('says so when it was never sent', () => {
    open([]);

    expect(root().textContent).toContain('has not been sent to anyone');
  });

  it('sends again to the customer and shows the log again', () => {
    open([]);

    button('Send again')!.click();
    http.expectOne({ method: 'POST', url }).flush([delivery({ status: 'queued', sent_at: null })]);
    http.expectOne({ method: 'GET', url }).flush([delivery({ status: 'queued', sent_at: null })]);
    fixture.detectChanges();

    expect(root().textContent).toContain('Waiting to be sent');
  });

  it('sends to another email address only when it is a valid one', () => {
    open([]);
    const input = root().querySelector('#delivery-email') as HTMLInputElement;

    input.value = 'not-an-email';
    input.dispatchEvent(new Event('input'));
    root().querySelector('form')!.dispatchEvent(new Event('submit'));
    http.expectNone({ method: 'POST', url });

    input.value = 'boss@example.com';
    input.dispatchEvent(new Event('input'));
    root().querySelector('form')!.dispatchEvent(new Event('submit'));
    const req = http.expectOne({ method: 'POST', url });
    expect(req.request.body).toEqual({ channel: 'email', recipient: 'boss@example.com' });
    req.flush([delivery({ recipient: 'boss@example.com' })]);
    http.expectOne({ method: 'GET', url }).flush([]);
  });

  it('retries a failed delivery', () => {
    open([delivery({ id: 7, status: 'failed', error: 'x' })]);

    button('Retry')!.click();
    http
      .expectOne({ method: 'POST', url: `${url}/7/retry` })
      .flush(delivery({ id: 7, status: 'queued' }));
    http.expectOne({ method: 'GET', url }).flush([]);
  });

  it('offers no sending to someone who may only read', () => {
    canSend = false;
    open([delivery({ status: 'failed', error: 'x' })]);

    expect(button('Send again')).toBeUndefined();
    expect(button('Retry')).toBeUndefined();
  });

  it('shows the answer of the server when sending is refused', () => {
    open([]);

    button('Send again')!.click();
    http
      .expectOne({ method: 'POST', url })
      .flush(
        { message: 'The customer has no preferred channel.' },
        { status: 422, statusText: 'x' },
      );
    fixture.detectChanges();

    expect(root().querySelector('[role=alert]')?.textContent).toContain('no preferred channel');
  });
});
