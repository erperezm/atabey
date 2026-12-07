import { Routes } from '@angular/router';

import { Home } from './features/home/home';

export const routes: Routes = [
  { path: '', component: Home, pathMatch: 'full' },
  {
    // Web installer and updater (ATB-0.8). Works before any user exists.
    path: 'install',
    loadComponent: () => import('./features/install/install-page').then((m) => m.InstallPage),
  },
  {
    // Latest server errors, for the platform administrator (ATB-0.14). The backend enforces
    // the permission; a sign-in guard and menu entry arrive with ATB-1.1 and ATB-2.4.
    path: 'admin/error-log',
    loadComponent: () =>
      import('./features/admin/error-log/error-log-page').then((m) => m.ErrorLogPage),
  },
];
