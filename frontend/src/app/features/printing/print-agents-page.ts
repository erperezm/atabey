import { DatePipe } from '@angular/common';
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
import { FormControl, ReactiveFormsModule, Validators } from '@angular/forms';
import { ActivatedRoute, RouterLink } from '@angular/router';
import { TranslocoPipe, TranslocoService } from '@jsverse/transloco';
import { Observable, timer } from 'rxjs';

import { PrintAgent, PrintAgentWithCode, PrintAgentsApi, PrintFormat } from './print-agents-api';

/** How often the list is read again to show who is online. */
const REFRESH_MS = 10_000;

/**
 * The print agents of the project (ATB-13.13): the admin pairs a new one and gets a code to type in
 * the agent once, renames agents, gets a new code for one not paired yet, and cuts one off. The code
 * is shown only right after it is made; the API answers 403 to everyone but the admin.
 */
@Component({
  selector: 'app-print-agents-page',
  imports: [ReactiveFormsModule, RouterLink, TranslocoPipe, DatePipe],
  templateUrl: './print-agents-page.html',
  styleUrl: './print-agents-page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class PrintAgentsPage implements OnInit {
  private readonly api = inject(PrintAgentsApi);
  private readonly transloco = inject(TranslocoService);
  private readonly destroyRef = inject(DestroyRef);
  private readonly projectId = Number(inject(ActivatedRoute).snapshot.paramMap.get('id'));

  protected readonly agents = signal<PrintAgent[] | null>(null);
  protected readonly failed = signal(false);
  protected readonly busy = signal(false);
  protected readonly error = signal<string | null>(null);
  /** The code just made, with the agent it is for; it is not kept anywhere else. */
  protected readonly shownCode = signal<{ alias: string; code: string } | null>(null);
  /** The agent being renamed, and the agent waiting for the second tap that cuts it off. */
  protected readonly renaming = signal<number | null>(null);
  protected readonly revoking = signal<number | null>(null);
  protected readonly backLink = ['/projects', this.projectId];

  protected readonly alias = new FormControl('', {
    nonNullable: true,
    validators: [Validators.required, Validators.maxLength(60)],
  });
  /** The paper chosen for the agent being paired and for the one being renamed. */
  protected readonly newFormat = new FormControl<PrintFormat>('ticket', { nonNullable: true });
  protected readonly format = new FormControl<PrintFormat>('ticket', { nonNullable: true });
  protected readonly newAlias = new FormControl('', {
    nonNullable: true,
    validators: [Validators.required, Validators.maxLength(60)],
  });

  ngOnInit(): void {
    this.load();
    // Who is online changes every few seconds, so the list is read again while the page is open.
    timer(REFRESH_MS, REFRESH_MS)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe(() => this.load());
  }

  protected pair(): void {
    if (this.newAlias.invalid) {
      this.newAlias.markAsTouched();
      return;
    }
    this.run(
      this.api.create(this.projectId, this.newAlias.value.trim(), this.newFormat.value),
      (agent) => {
        this.showCode(agent);
        this.newAlias.reset('');
      },
    );
  }

  protected renewCode(agent: PrintAgent): void {
    this.run(this.api.renewCode(this.projectId, agent.id), (made) => this.showCode(made));
  }

  protected startRename(agent: PrintAgent): void {
    this.alias.setValue(agent.alias);
    this.format.setValue(agent.format);
    this.renaming.set(agent.id);
  }

  protected saveRename(agent: PrintAgent): void {
    if (this.alias.invalid) {
      this.alias.markAsTouched();
      return;
    }
    this.run(
      this.api.rename(this.projectId, agent.id, this.alias.value.trim(), this.format.value),
      () => this.renaming.set(null),
    );
  }

  /** The first tap asks to be sure; the second one cuts the agent off. */
  protected revoke(agent: PrintAgent): void {
    if (this.revoking() !== agent.id) {
      this.revoking.set(agent.id);
      return;
    }
    this.run(this.api.revoke(this.projectId, agent.id), () => this.revoking.set(null));
  }

  private showCode(agent: PrintAgentWithCode): void {
    this.shownCode.set({ alias: agent.alias, code: agent.pairing_code });
  }

  private load(): void {
    this.api
      .list(this.projectId)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: (list) => this.agents.set(list),
        error: () => this.failed.set(true),
      });
  }

  /** Runs a change, then shows the list again. */
  private run<T>(change: Observable<T>, done: (result: T) => void): void {
    if (this.busy()) {
      return;
    }
    this.busy.set(true);
    this.error.set(null);
    change.pipe(takeUntilDestroyed(this.destroyRef)).subscribe({
      next: (result) => {
        this.busy.set(false);
        done(result);
        this.load();
      },
      error: (e: HttpErrorResponse) => {
        this.busy.set(false);
        this.error.set(e.error?.message ?? this.transloco.translate('printAgents.error'));
      },
    });
  }
}
