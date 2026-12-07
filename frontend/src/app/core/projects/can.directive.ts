import { Directive, TemplateRef, ViewContainerRef, effect, inject, input } from '@angular/core';

import { ProjectPermissions } from './project-permissions';

/**
 * Shows its element only when the user holds the permission in the active project (ATB-2.4):
 * `<button *appCan="'products.delete'">`. A convenience for the screen, not a protection —
 * the server checks every request.
 */
@Directive({ selector: '[appCan]' })
export class CanDirective {
  readonly appCan = input.required<string>();

  private readonly permissions = inject(ProjectPermissions);
  private readonly template = inject(TemplateRef<unknown>);
  private readonly container = inject(ViewContainerRef);
  private shown = false;

  constructor() {
    effect(() => {
      const allowed = this.permissions.can(this.appCan());
      if (allowed && !this.shown) {
        this.container.createEmbeddedView(this.template);
      } else if (!allowed && this.shown) {
        this.container.clear();
      }
      this.shown = allowed;
    });
  }
}
