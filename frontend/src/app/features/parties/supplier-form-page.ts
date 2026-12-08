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
import { Supplier, SupplierInput, SuppliersApi } from './suppliers-api';

/**
 * Creates or edits a supplier (ATB-4.1). The same form serves both: with a `supplierId` in the
 * address it loads that supplier. The server checks the cédula or RNC digit and answers the
 * reason when it refuses.
 */
@Component({
  selector: 'app-supplier-form-page',
  imports: [ReactiveFormsModule, RouterLink, TranslocoPipe, ButtonModule, InputTextModule],
  templateUrl: './supplier-form-page.html',
  styleUrl: './supplier-form-page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class SupplierFormPage implements OnInit {
  private readonly suppliers = inject(SuppliersApi);
  private readonly notifier = inject(Notifier);
  private readonly transloco = inject(TranslocoService);
  private readonly router = inject(Router);
  private readonly destroyRef = inject(DestroyRef);
  private readonly params = inject(ActivatedRoute).snapshot.paramMap;

  protected readonly projectId = Number(this.params.get('id'));
  /** The supplier being edited; null when creating. */
  protected readonly supplierId = this.params.get('supplierId')
    ? Number(this.params.get('supplierId'))
    : null;
  protected readonly loaded = signal(false);
  protected readonly failed = signal(false);
  protected readonly busy = signal(false);
  /** Messages of the server by field, plus `_` for a failure without a field. */
  protected readonly errors = signal<Record<string, string>>({});
  protected readonly listLink = ['/projects', this.projectId, 'suppliers'];

  protected readonly form = inject(FormBuilder).nonNullable.group({
    document_type: ['rnc' as Supplier['document_type']],
    document_number: ['', [Validators.required, Validators.maxLength(20)]],
    name: ['', [Validators.required, Validators.maxLength(160)]],
    contact_name: ['', Validators.maxLength(120)],
    phone: ['', Validators.maxLength(30)],
    email: ['', [Validators.email, Validators.maxLength(160)]],
    currency: ['DOP' as Supplier['currency']],
    credit_days: [0, [Validators.required, Validators.min(0), Validators.max(365)]],
    lead_time_days: [null as number | null, [Validators.min(0), Validators.max(365)]],
    active: [true],
  });

  ngOnInit(): void {
    const source: Observable<Supplier | null> =
      this.supplierId === null ? of(null) : this.suppliers.get(this.projectId, this.supplierId);
    source.pipe(takeUntilDestroyed(this.destroyRef)).subscribe({
      next: (supplier) => {
        if (supplier) this.fill(supplier);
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
    const input: SupplierInput = {
      ...value,
      document_number: value.document_number.trim(),
      name: value.name.trim(),
      contact_name: blank(value.contact_name),
      phone: blank(value.phone),
      email: blank(value.email),
    };
    const request =
      this.supplierId === null
        ? this.suppliers.create(this.projectId, input)
        : this.suppliers.update(this.projectId, this.supplierId, input);

    request.pipe(takeUntilDestroyed(this.destroyRef)).subscribe({
      next: () => {
        this.notifier.success(this.transloco.translate('suppliers.saved'));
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
            : { _: this.transloco.translate('suppliers.error') },
        );
      },
    });
  }

  private fill(supplier: Supplier): void {
    this.form.setValue({
      document_type: supplier.document_type,
      document_number: supplier.document_number,
      name: supplier.name,
      contact_name: supplier.contact_name ?? '',
      phone: supplier.phone ?? '',
      email: supplier.email ?? '',
      currency: supplier.currency,
      credit_days: supplier.credit_days,
      lead_time_days: supplier.lead_time_days,
      active: supplier.active,
    });
  }
}
