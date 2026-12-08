import { HttpErrorResponse } from '@angular/common/http';
import {
  ChangeDetectionStrategy,
  Component,
  DestroyRef,
  OnInit,
  inject,
  input,
  output,
  signal,
} from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { TranslocoPipe, TranslocoService } from '@jsverse/transloco';
import { ButtonModule } from 'primeng/button';
import { InputTextModule } from 'primeng/inputtext';
import { Observable } from 'rxjs';

import { CanDirective } from '../../core/projects/can.directive';
import { Packaging, PackagingInput, ProductsApi } from './products-api';
import { Unit } from './units-api';

/**
 * The packagings of one product (ATB-3.6): box of 10, pallet of 500… Stock is always counted in
 * the product's base unit; a packaging only says how many of them it holds. Shown inside the
 * product form once the product exists.
 */
@Component({
  selector: 'app-packagings-panel',
  imports: [ReactiveFormsModule, TranslocoPipe, ButtonModule, InputTextModule, CanDirective],
  templateUrl: './packagings-panel.html',
  styleUrl: './packagings-panel.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class PackagingsPanel implements OnInit {
  readonly projectId = input.required<number>();
  readonly productId = input.required<number>();
  readonly unit = input.required<Pick<Unit, 'name' | 'symbol'>>();
  /** The packagings the product came with; the panel keeps its own copy after that. */
  readonly initial = input<Packaging[]>([]);

  /** Fires after a packaging is added, edited or removed, so what depends on them can refresh. */
  readonly changed = output<void>();

  private readonly api = inject(ProductsApi);
  private readonly transloco = inject(TranslocoService);
  private readonly destroyRef = inject(DestroyRef);

  protected readonly packagings = signal<Packaging[]>([]);
  protected readonly editing = signal<number | null>(null);
  protected readonly busy = signal(false);
  protected readonly error = signal<string | null>(null);

  protected readonly form = inject(FormBuilder).nonNullable.group({
    name: ['', [Validators.required, Validators.maxLength(60)]],
    factor: [null as number | null, [Validators.required, Validators.min(1.001)]],
    sale_price: [null as number | null, Validators.min(0)],
  });

  ngOnInit(): void {
    this.packagings.set(this.initial());
  }

  protected edit(packaging: Packaging): void {
    this.error.set(null);
    this.editing.set(packaging.id);
    this.form.setValue({
      name: packaging.name,
      factor: Number(packaging.factor),
      sale_price: packaging.sale_price === null ? null : Number(packaging.sale_price),
    });
  }

  protected cancel(): void {
    this.editing.set(null);
    this.form.reset();
  }

  protected save(): void {
    if (this.form.invalid || this.busy()) {
      this.form.markAllAsTouched();
      return;
    }
    const value = this.form.getRawValue();
    const input: PackagingInput = {
      name: value.name.trim(),
      factor: value.factor as number,
      sale_price: value.sale_price,
    };
    const id = this.editing();
    const request =
      id === null
        ? this.api.addPackaging(this.projectId(), this.productId(), input)
        : this.api.updatePackaging(this.projectId(), this.productId(), id, input);

    this.run(request, (saved) => {
      const kept = this.packagings().filter((p) => p.id !== saved.id);
      this.packagings.set([...kept, saved].sort((a, b) => Number(a.factor) - Number(b.factor)));
      this.cancel();
      this.changed.emit();
    });
  }

  protected remove(packaging: Packaging): void {
    this.run(this.api.removePackaging(this.projectId(), this.productId(), packaging.id), () => {
      this.packagings.set(this.packagings().filter((p) => p.id !== packaging.id));
      if (this.editing() === packaging.id) this.cancel();
      this.changed.emit();
    });
  }

  private run<T>(request: Observable<T>, done: (result: T) => void): void {
    this.busy.set(true);
    this.error.set(null);
    request.pipe(takeUntilDestroyed(this.destroyRef)).subscribe({
      next: (result) => {
        this.busy.set(false);
        done(result);
      },
      error: (err: HttpErrorResponse) => {
        this.busy.set(false);
        const fields = (err.error as { errors?: Record<string, string[]> } | null)?.errors;
        this.error.set(
          (err.status === 422 ? Object.values(fields ?? {})[0]?.[0] : undefined) ??
            this.transloco.translate('packagings.error'),
        );
      },
    });
  }
}
