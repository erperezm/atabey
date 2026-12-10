import { HttpErrorResponse } from '@angular/common/http';
import {
  ChangeDetectionStrategy,
  Component,
  DestroyRef,
  OnInit,
  inject,
  signal,
} from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { TranslocoPipe, TranslocoService } from '@jsverse/transloco';
import { ButtonModule } from 'primeng/button';
import { InputTextModule } from 'primeng/inputtext';
import { Observable, of } from 'rxjs';

import { Notifier } from '../../core/notifications/notifier';
import { Channel, Customer, CustomerInput, CustomersApi } from './customers-api';
import { DocumentType } from './suppliers-api';

/**
 * Creates or edits a customer (ATB-4.2). The same form serves both: with a `customerId` in the
 * address it loads that customer. The tax id is optional (a fiscal receipt asks for it later); when
 * given, the server checks its digit. Phones are saved as +1809…; the server answers the reason
 * when it refuses something.
 */
@Component({
  selector: 'app-customer-form-page',
  imports: [ReactiveFormsModule, RouterLink, TranslocoPipe, ButtonModule, InputTextModule],
  templateUrl: './customer-form-page.html',
  styleUrl: './customer-form-page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class CustomerFormPage implements OnInit {
  private readonly customers = inject(CustomersApi);
  private readonly notifier = inject(Notifier);
  private readonly transloco = inject(TranslocoService);
  private readonly router = inject(Router);
  private readonly destroyRef = inject(DestroyRef);
  private readonly params = inject(ActivatedRoute).snapshot.paramMap;

  protected readonly projectId = Number(this.params.get('id'));
  /** The customer being edited; null when creating. */
  protected readonly customerId = this.params.get('customerId')
    ? Number(this.params.get('customerId'))
    : null;
  /** True for the project's own customer for internal use: it can never be switched off. */
  protected readonly internal = signal(false);
  protected readonly loaded = signal(false);
  protected readonly failed = signal(false);
  protected readonly busy = signal(false);
  /** Messages of the server by field, plus `_` for a failure without a field. */
  protected readonly errors = signal<Record<string, string>>({});
  protected readonly listLink = ['/projects', this.projectId, 'customers'];

  /** The ways a document can reach the customer, in the order they are offered. */
  protected readonly channels: Channel[] = ['whatsapp', 'telegram', 'email'];

  protected readonly form = inject(FormBuilder).nonNullable.group({
    document_type: ['' as DocumentType | ''],
    document_number: ['', Validators.maxLength(20)],
    name: ['', [Validators.required, Validators.maxLength(160)]],
    email: ['', [Validators.email, Validators.maxLength(160)]],
    phone: ['', Validators.maxLength(30)],
    whatsapp: ['', Validators.maxLength(30)],
    telegram: ['', Validators.maxLength(64)],
    preferred_channels: [[] as Channel[]],
    credit_days: [0, [Validators.required, Validators.min(0), Validators.max(365)]],
    credit_limit: [null as number | null, [Validators.min(0)]],
    suspend_after_days: [30 as number | null, [Validators.min(1), Validators.max(365)]],
    active: [true],
  });

  ngOnInit(): void {
    const source: Observable<Customer | null> =
      this.customerId === null ? of(null) : this.customers.get(this.projectId, this.customerId);
    source.pipe(takeUntilDestroyed(this.destroyRef)).subscribe({
      next: (customer) => {
        if (customer) this.fill(customer);
        this.loaded.set(true);
      },
      error: () => this.failed.set(true),
    });
  }

  protected save(): void {
    if (this.form.invalid || this.busy()) {
      this.form.markAllAsTouched();
      return;
    }
    this.busy.set(true);
    this.errors.set({});

    const value = this.form.getRawValue();
    // Empty optional texts travel as null so the server stores "none", not an empty string.
    const blank = (text: string): string | null => text.trim() || null;
    const input: CustomerInput = {
      ...value,
      document_type: value.document_type || null,
      document_number: blank(value.document_number),
      name: value.name.trim(),
      email: blank(value.email),
      phone: blank(value.phone),
      whatsapp: blank(value.whatsapp),
      telegram: blank(value.telegram),
    };
    const request =
      this.customerId === null
        ? this.customers.create(this.projectId, input)
        : this.customers.update(this.projectId, this.customerId, input);

    request.pipe(takeUntilDestroyed(this.destroyRef)).subscribe({
      next: () => {
        this.notifier.success(this.transloco.translate('customers.saved'));
        void this.router.navigate(this.listLink);
      },
      error: (err: HttpErrorResponse) => {
        this.busy.set(false);
        const fields = (err.error as { errors?: Record<string, string[]> } | null)?.errors;
        const first = Object.fromEntries(
          Object.entries(fields ?? {}).map(([field, messages]) => [field, messages[0]]),
        );
        this.errors.set(
          err.status === 422 && Object.keys(first).length > 0
            ? first
            : { _: this.transloco.translate('customers.error') },
        );
      },
    });
  }

  /** Adds or removes a channel from the preferred ones, keeping the offered order. */
  protected toggleChannel(channel: Channel, checked: boolean): void {
    const chosen = new Set(this.form.controls.preferred_channels.value);
    if (checked) chosen.add(channel);
    else chosen.delete(channel);
    this.form.controls.preferred_channels.setValue(this.channels.filter((c) => chosen.has(c)));
  }

  protected isPreferred(channel: Channel): boolean {
    return this.form.controls.preferred_channels.value.includes(channel);
  }

  private fill(customer: Customer): void {
    this.internal.set(customer.is_internal);
    this.form.setValue({
      document_type: customer.document_type ?? '',
      document_number: customer.document_number ?? '',
      name: customer.name,
      email: customer.email ?? '',
      phone: customer.phone ?? '',
      whatsapp: customer.whatsapp ?? '',
      telegram: customer.telegram ?? '',
      preferred_channels: customer.preferred_channels,
      credit_days: customer.credit_days,
      credit_limit: customer.credit_limit === null ? null : Number(customer.credit_limit),
      suspend_after_days: customer.suspend_after_days,
      active: customer.active,
    });
  }
}
