import { Routes } from '@angular/router';

import { Home } from './features/home/home';

export const routes: Routes = [
  { path: '', component: Home, pathMatch: 'full' },
  {
    // Web installer and updater (ATB-0.8). Works before any user exists.
    path: 'install',
    loadComponent: () => import('./features/install/install-page').then((m) => m.InstallPage),
  },
];
