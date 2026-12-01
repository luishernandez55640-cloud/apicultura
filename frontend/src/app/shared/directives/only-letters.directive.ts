import { Directive, ElementRef, HostListener, Input, inject } from '@angular/core';
import { NgControl } from '@angular/forms';

/**
 * Directiva (Unidad 1.5) que bloquea en tiempo real números y símbolos no permitidos
 * en campos de solo texto (teclado y pegado).
 */
@Directive({
  selector: '[appOnlyLetters]',
  standalone: true,
})
export class OnlyLettersDirective {
  private readonly el = inject(ElementRef<HTMLInputElement>);
  private readonly ngControl = inject(NgControl, { optional: true });

  @Input() allowSymbols = ',/-';

  @HostListener('input')
  onInput(): void {
    const input = this.el.nativeElement;
    const escaped = this.allowSymbols.replace(/[-/\\^$*+?.()|[\]{}]/g, '\\$&');
    const regex = new RegExp(`[^A-Za-zÁÉÍÓÚáéíóúÑñÜü\\s.${escaped}]`, 'g');
    const cleaned = input.value.replace(regex, '');

    if (cleaned !== input.value) {
      input.value = cleaned;
      this.ngControl?.control?.setValue(cleaned, { emitEvent: true });
    }
  }
}
