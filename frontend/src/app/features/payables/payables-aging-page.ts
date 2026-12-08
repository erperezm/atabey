import {
  ChangeDetectionStrategy,
  Component,
  DestroyRef,
  OnInit,
  inject,
  signal,
} from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { FormControl, ReactiveFormsModule } from '@angular/forms';
import { ActivatedRoute, RouterLink } from '@angular/router';
import { TranslocoPipe } from '@jsverse/transloco';
import { InputTextModule } from 'primeng/inputtext';

import { Aging, PayablesApi } from './payables-api';

/** What the project owes grouped by days overdue, per supplier and currency (ATB-10.4). */
@Component({
  selector: 'app-payables-aging-page',
  imports: [ReactiveFormsModule, RouterLink, TranslocoPipe, InputTextModule],
  templateUrl: './payables-aging-page.html',
  styleUrl: './payables-aging-page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class PayablesAgingPage implements OnInit {
  private readonly api = inject(PayablesApi);
  private readonly destroyRef = inject(DestroyRef);
  protected readonly projectId = Number(inject(ActivatedRoute).snapshot.paramMap.get('id'));

  protected readonly aging = signal<Aging | null>(null);
  protected readonly failed = signal(false);
  protected readonly asOf = new FormControl('', { nonNullable: true });
  protected readonly buckets = ['current', 'd1_30', 'd31_60', 'd61_90', 'd90_plus'] as const;
  protected readonly listLink = ['/projects', this.projectId, 'payables'];

  ngOnInit(): void {
    this.load();
  }

  protected load(): void {
    this.failed.set(false);
    this.api
      .aging(this.projectId, this.asOf.value)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({ next: (aging) => this.aging.set(aging), error: () => this.failed.set(true) });
  }
}
