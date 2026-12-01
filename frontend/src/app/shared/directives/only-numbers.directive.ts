import { Directive, ElementRef, HostListener, Input, inject } from '@angular/core';
import { NgControl } from '@angular/forms';

/**
 * Directiva (Unidad 1.5) que bloquea en tiempo real letras y caracteres no numéricos
 * en campos de teléfono o números enteros.
 */
@Directive({
  selector: '[appOnlyNumbers]',
  standalone: true,
})
export class OnlyNumbersDirective {
  private readonly el = inject(ElementRef<HTMLInputElement>);
  private readonly ngControl = inject(NgControl, { optional: true });

  @Input() allowDash = false;

  @HostListener('input')
  onInput(): void {
    const input = this.el.nativeElement;
    const regex = this.allowDash ? /[^\d-]/g : /\D/g;
    const cleaned = input.value.replace(regex, '');

    if (cleaned !== input.value) {
      input.value = cleaned;
      this.ngControl?.control?.setValue(cleaned, { emitEvent: true });
    }
  }
}
