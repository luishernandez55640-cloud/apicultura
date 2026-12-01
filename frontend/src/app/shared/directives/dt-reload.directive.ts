import { Directive, Input, TemplateRef, ViewContainerRef, inject } from '@angular/core';

/**
 * Structural directive that cleanly recreates its embedded view whenever the
 * bound data reference changes, preventing DataTables DOM mutations from
 * breaking Angular @for comment anchors.
 */
@Directive({
  selector: '[appDtReload]',
  standalone: true,
})
export class DtReloadDirective {
  private readonly tpl = inject(TemplateRef<unknown>);
  private readonly vcr = inject(ViewContainerRef);

  @Input() set appDtReload(_value: unknown) {
    this.vcr.clear();
    this.vcr.createEmbeddedView(this.tpl);
  }
}
