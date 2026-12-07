import { inject } from '@angular/core';
import { CanActivateFn, Router } from '@angular/router';

import { Session } from '../auth/session';

/**
 * The start page sends people to their project (ATB-2.3 and the end of ATB-1.1): the one they
 * worked in last, or else the first they belong to. Someone with no project stays on the plain
 * welcome screen — the platform admin before creating the first one, for example.
 */
export const homeRedirectGuard: CanActivateFn = async () => {
  const session = inject(Session);
  const router = inject(Router);
  const user = await session.restore();

  const projects = user?.projects ?? [];
  const target = projects.find((p) => p.id === user?.last_project_id) ?? projects[0];
  return target ? router.createUrlTree(['/projects', target.id]) : true;
};
