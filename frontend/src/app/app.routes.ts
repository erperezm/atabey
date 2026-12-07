import { Routes } from '@angular/router';

import { authGuard, guestGuard, platformAdminGuard } from './core/auth/guards';
import { Home } from './features/home/home';

export const routes: Routes = [
  { path: '', component: Home, pathMatch: 'full', canActivate: [authGuard] },
  {
    path: 'login',
    canActivate: [guestGuard],
    loadComponent: () => import('./features/auth/login-page').then((m) => m.LoginPage),
  },
  {
    path: 'forgot-password',
    canActivate: [guestGuard],
    loadComponent: () =>
      import('./features/auth/forgot-password-page').then((m) => m.ForgotPasswordPage),
  },
  {
    path: 'reset-password',
    canActivate: [guestGuard],
    loadComponent: () =>
      import('./features/auth/reset-password-page').then((m) => m.ResetPasswordPage),
  },
  {
    path: 'profile',
    canActivate: [authGuard],
    loadComponent: () => import('./features/profile/profile-page').then((m) => m.ProfilePage),
  },
  {
    // Web installer and updater (ATB-0.8). Works before any user exists.
    path: 'install',
    loadComponent: () => import('./features/install/install-page').then((m) => m.InstallPage),
  },
  {
    // Latest server errors, for the platform administrator (ATB-0.14). The API enforces the
    // permission as well; the guard only keeps the screen away from everyone else.
    path: 'admin/error-log',
    canActivate: [authGuard, platformAdminGuard],
    loadComponent: () =>
      import('./features/admin/error-log/error-log-page').then((m) => m.ErrorLogPage),
  },
];
