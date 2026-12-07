import { inject } from '@angular/core';
import { CanActivateFn, Router } from '@angular/router';

import { Session } from './session';

// Note: `inject()` only works before the first `await`, so each guard grabs what it needs first.

/** Only for signed-in users; everyone else goes to the sign-in screen and comes back after. */
export const authGuard: CanActivateFn = async (_route, state) => {
  const session = inject(Session);
  const router = inject(Router);
  const user = await session.restore();
  return user ? true : router.createUrlTree(['/login'], { queryParams: { returnUrl: state.url } });
};

/** For the sign-in screen: someone already signed in has nothing to do there. */
export const guestGuard: CanActivateFn = async () => {
  const session = inject(Session);
  const router = inject(Router);
  const user = await session.restore();
  return user ? router.createUrlTree(['/']) : true;
};

/** Only for the platform administrator. The API enforces it too; this just hides the screen. */
export const platformAdminGuard: CanActivateFn = async () => {
  const session = inject(Session);
  const router = inject(Router);
  const user = await session.restore();
  return user?.is_platform_admin ? true : router.createUrlTree(['/']);
};
