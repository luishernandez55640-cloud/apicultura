import { Pipe, PipeTransform } from '@angular/core';

/**
 * Pipe personalizado (Unidad 1.8) para formatear pesos apícolas en kilogramos.
 */
@Pipe({
  name: 'formatoKg',
  standalone: true,
})
export class FormatoKgPipe implements PipeTransform {
  transform(value: number | string | null | undefined, decimals = 2): string {
    const num = Number(value ?? 0);
    if (Number.isNaN(num)) return '0.00 kg';
    return `${num.toLocaleString('es-MX', {
      minimumFractionDigits: decimals,
      maximumFractionDigits: decimals,
    })} kg`;
  }
}
