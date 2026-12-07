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

import { Notifier } from '../../../core/notifications/notifier';
import { BASE_CURRENCIES, ProjectInput, ProjectsApi } from './projects-api';

/**
 * Create or edit a project (ATB-2.1): name, description, tax data (RNC or cédula and address)
 * and the base currency. The logo arrives with the product images story (ATB-3.5).
 * The id in the address means "edit"; without it the form creates.
 */
@Component({
  selector: 'app-project-form-page',
  imports: [ReactiveFormsModule, RouterLink, TranslocoPipe, ButtonModule, InputTextModule],
  templateUrl: './project-form-page.html',
  styleUrl: './project-form-page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class ProjectFormPage implements OnInit {
  private readonly api = inject(ProjectsApi);
  private readonly router = inject(Router);
  private readonly notifier = inject(Notifier);
  private readonly transloco = inject(TranslocoService);
  private readonly destroyRef = inject(DestroyRef);
  private readonly id = Number(inject(ActivatedRoute).snapshot.paramMap.get('id')) || null;

  protected readonly currencies = BASE_CURRENCIES;
  protected readonly editing = this.id !== null;
  protected readonly busy = signal(false);
  protected readonly loadFailed = signal(false);
  protected readonly error = signal<string | null>(null);

  protected readonly form = inject(FormBuilder).nonNullable.group({
    name: ['', [Validators.required, Validators.maxLength(255)]],
    description: [''],
    tax_id: [''],
    address: [''],
    base_currency: ['DOP' as (typeof BASE_CURRENCIES)[number]],
  });

  ngOnInit(): void {
    if (this.id === null) {
      return;
    }
    this.api
      .get(this.id)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: (project) =>
          this.form.patchValue({
            name: project.name,
            description: project.description ?? '',
            tax_id: project.tax_id ?? '',
            address: project.address ?? '',
            base_currency: project.base_currency,
          }),
        error: () => this.loadFailed.set(true),
      });
  }

  protected submit(): void {
    if (this.form.invalid || this.busy()) {
      this.form.markAllAsTouched();
      return;
    }
    this.busy.set(true);
    this.error.set(null);

    const value = this.form.getRawValue();
    // An empty optional field is "nothing recorded", not an empty text.
    const input: ProjectInput = {
      name: value.name.trim(),
      description: value.description.trim() || null,
      tax_id: value.tax_id.trim() || null,
      address: value.address.trim() || null,
      base_currency: value.base_currency,
    };

    const saved = this.id === null ? this.api.create(input) : this.api.update(this.id, input);
    saved.subscribe({
      next: () => {
        this.notifier.success(this.transloco.translate('projects.saved'));
        void this.router.navigateByUrl('/admin/projects');
      },
      error: (err: HttpErrorResponse) => {
        this.busy.set(false);
        this.error.set(this.messageFor(err));
      },
    });
  }

  private messageFor(err: HttpErrorResponse): string {
    const errors = (err.error as { errors?: Record<string, string[]> } | null)?.errors;
    const first = err.status === 422 ? Object.values(errors ?? {})[0]?.[0] : undefined;
    return first ?? this.transloco.translate('projects.saveError');
  }
}
