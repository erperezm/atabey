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
import { ActivatedRoute, RouterLink } from '@angular/router';
import { TranslocoPipe, TranslocoService } from '@jsverse/transloco';
import { ButtonModule } from 'primeng/button';
import { InputTextModule } from 'primeng/inputtext';

import { Notifier } from '../../core/notifications/notifier';
import { Member, MembersApi, NewMember, PROJECT_ROLES, ProjectRole } from './members-api';

/**
 * Members of one project and their roles (ATB-2.2): list, change a role, and add someone —
 * an existing user by email, or a new one with a name and a first password. The API lets in
 * only the platform admin and that project's admin; this screen just shows the answer.
 */
@Component({
  selector: 'app-members-page',
  imports: [ReactiveFormsModule, RouterLink, TranslocoPipe, ButtonModule, InputTextModule],
  templateUrl: './members-page.html',
  styleUrl: './members-page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class MembersPage implements OnInit {
  private readonly api = inject(MembersApi);
  private readonly notifier = inject(Notifier);
  private readonly transloco = inject(TranslocoService);
  private readonly destroyRef = inject(DestroyRef);
  private readonly projectId = Number(inject(ActivatedRoute).snapshot.paramMap.get('id'));

  protected readonly roles = PROJECT_ROLES;
  protected readonly members = signal<Member[] | null>(null);
  protected readonly failed = signal(false);
  protected readonly busy = signal(false);
  /** The member whose removal is waiting for a second click, so it is never accidental. */
  protected readonly removing = signal<number | null>(null);
  protected readonly error = signal<string | null>(null);

  protected readonly form = inject(FormBuilder).nonNullable.group({
    email: ['', [Validators.required, Validators.email]],
    role: ['operator' as ProjectRole],
    name: [''],
    password: [''],
  });

  ngOnInit(): void {
    this.reload();
  }

  protected changeRole(member: Member, role: ProjectRole): void {
    if (role === member.role) {
      return;
    }
    this.api.changeRole(this.projectId, member.user_id, role).subscribe({
      next: () => {
        this.notifier.success(this.transloco.translate('members.roleChanged'));
        this.reload();
      },
      error: (err: HttpErrorResponse) => {
        this.notifier.error(this.messageFor(err));
        this.reload(); // put the selector back to what the server has
      },
    });
  }

  protected remove(member: Member): void {
    this.removing.set(null);
    this.api.remove(this.projectId, member.user_id).subscribe({
      next: () => {
        this.notifier.success(this.transloco.translate('members.removed'));
        this.reload();
      },
      error: (err: HttpErrorResponse) => this.notifier.error(this.messageFor(err)),
    });
  }

  protected add(): void {
    if (this.form.invalid || this.busy()) {
      this.form.markAllAsTouched();
      return;
    }
    this.busy.set(true);
    this.error.set(null);

    const value = this.form.getRawValue();
    const member: NewMember = { email: value.email.trim(), role: value.role };
    // Only a new user needs these; an existing one is added by email alone.
    if (value.name.trim()) {
      member.name = value.name.trim();
    }
    if (value.password) {
      member.password = value.password;
    }

    this.api.add(this.projectId, member).subscribe({
      next: () => {
        this.busy.set(false);
        this.form.reset({ email: '', role: 'operator', name: '', password: '' });
        this.notifier.success(this.transloco.translate('members.added'));
        this.reload();
      },
      error: (err: HttpErrorResponse) => {
        this.busy.set(false);
        this.error.set(this.messageFor(err));
      },
    });
  }

  private reload(): void {
    this.failed.set(false);
    this.api
      .list(this.projectId)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: (members) => this.members.set(members),
        error: () => this.failed.set(true),
      });
  }

  private messageFor(err: HttpErrorResponse): string {
    const errors = (err.error as { errors?: Record<string, string[]>; message?: string } | null)
      ?.errors;
    const first = err.status === 422 ? Object.values(errors ?? {})[0]?.[0] : undefined;
    return first ?? this.transloco.translate('members.error');
  }
}
