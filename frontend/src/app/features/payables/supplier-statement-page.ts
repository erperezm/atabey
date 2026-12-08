import {
  ChangeDetectionStrategy,
  Component,
  DestroyRef,
  OnInit,
  inject,
  signal,
} from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { FormBuilder, ReactiveFormsModule } from '@angular/forms';
import { ActivatedRoute, RouterLink } from '@angular/router';
import { TranslocoPipe } from '@jsverse/transloco';
import { InputTextModule } from 'primeng/inputtext';

import { PayablesApi, SupplierStatement } from './payables-api';

/** A supplier's invoices, payments and balance over a date range (ATB-10.3). */
@Component({
  selector: 'app-supplier-statement-page',
  imports: [ReactiveFormsModule, RouterLink, TranslocoPipe, InputTextModule],
  templateUrl: './supplier-statement-page.html',
  styleUrl: './supplier-statement-page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class SupplierStatementPage implements OnInit {
  private readonly api = inject(PayablesApi);
  private readonly destroyRef = inject(DestroyRef);
  private readonly route = inject(ActivatedRoute).snapshot.paramMap;
  protected readonly projectId = Number(this.route.get('id'));
  protected readonly supplierId = Number(this.route.get('supplierId'));

  protected readonly statement = signal<SupplierStatement | null>(null);
  protected readonly failed = signal(false);
  protected readonly range = inject(FormBuilder).nonNullable.group({ from: '', to: '' });
  protected readonly listLink = ['/projects', this.projectId, 'payables'];

  ngOnInit(): void {
    this.load();
  }

  protected load(): void {
    this.failed.set(false);
    const { from, to } = this.range.getRawValue();
    this.api
      .statement(this.projectId, this.supplierId, from, to)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({ next: (s) => this.statement.set(s), error: () => this.failed.set(true) });
  }
}
