import { HttpErrorResponse } from '@angular/common/http';
import {
  ChangeDetectionStrategy,
  Component,
  DestroyRef,
  inject,
  input,
  linkedSignal,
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
import { Barcode, Packaging, ProductsApi } from './products-api';
import { Unit } from './units-api';

/**
 * The barcodes of one product (ATB-3.7). Each belongs to the single unit or to one packaging, so
 * a reading tells both the product and whether it is a box or a unit. A code is typed, or a
 * scanner types it into the box (it sends the digits and presses Enter, which submits).
 */
@Component({
  selector: 'app-barcodes-panel',
  imports: [ReactiveFormsModule, TranslocoPipe, ButtonModule, InputTextModule, CanDirective],
  templateUrl: './barcodes-panel.html',
  styleUrl: './barcodes-panel.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class BarcodesPanel {
  readonly projectId = input.required<number>();
  readonly productId = input.required<number>();
  readonly unit = input.required<Pick<Unit, 'name' | 'symbol'>>();
  readonly packagings = input<Packaging[]>([]);
  /** The barcodes the product came with; follows the product when it is reloaded. */
  readonly initial = input<Barcode[]>([]);
  /** Fires after a barcode is added or removed. */
  readonly changed = output<void>();

  private readonly api = inject(ProductsApi);
  private readonly transloco = inject(TranslocoService);
  private readonly destroyRef = inject(DestroyRef);

  protected readonly barcodes = linkedSignal(() => this.initial());
  protected readonly busy = signal(false);
  protected readonly error = signal<string | null>(null);

  protected readonly form = inject(FormBuilder).nonNullable.group({
    code: ['', [Validators.required, Validators.maxLength(48)]],
    // Empty (null) is the base unit.
    packaging_id: null as number | null,
  });

  /** What a barcode stands for: a packaging by name, or the base unit. */
  protected targetOf(barcode: Barcode): string {
    return this.packagings().find((p) => p.id === barcode.packaging_id)?.name ?? this.unit().name;
  }

  protected add(): void {
    if (this.form.invalid || this.busy()) {
      this.form.markAllAsTouched();
      return;
    }
    const { code, packaging_id } = this.form.getRawValue();
    this.run(
      () => this.api.addBarcode(this.projectId(), this.productId(), code.trim(), packaging_id),
      (saved) => {
        this.barcodes.set([...this.barcodes(), saved]);
        // Keep the target: the next barcode is often another one of the same packaging.
        this.form.controls.code.reset();
      },
    );
  }

  protected remove(barcode: Barcode): void {
    this.run(
      () => this.api.removeBarcode(this.projectId(), this.productId(), barcode.id),
      () => this.barcodes.set(this.barcodes().filter((b) => b.id !== barcode.id)),
    );
  }

  private run<T>(start: () => Observable<T>, done: (result: T) => void): void {
    this.busy.set(true);
    this.error.set(null);
    start()
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: (result) => {
          this.busy.set(false);
          done(result);
          this.changed.emit();
        },
        error: (err: HttpErrorResponse) => {
          this.busy.set(false);
          const fields = (err.error as { errors?: Record<string, string[]> } | null)?.errors;
          this.error.set(
            (err.status === 422 ? Object.values(fields ?? {})[0]?.[0] : undefined) ??
              this.transloco.translate('barcodes.error'),
          );
        },
      });
  }
}
