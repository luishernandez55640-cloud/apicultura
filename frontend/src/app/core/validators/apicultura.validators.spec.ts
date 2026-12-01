import { FormControl, FormGroup } from '@angular/forms';
import { describe, it, expect } from 'vitest';
import {
  fechaRetiroMayorIgualValidator,
  noFechaFuturaValidator,
} from './apicultura.validators';

describe('Apicultura Reactive Form Validators', () => {
  it('rechaza fechas futuras en inspecciones (RF-02)', () => {
    const validator = noFechaFuturaValidator();
    const tomorrow = new Date(Date.now() + 86400000).toISOString().slice(0, 10);
    const control = new FormControl(tomorrow);

    expect(validator(control)).toEqual({ fechaFutura: true });
  });

  it('acepta la fecha actual en inspecciones', () => {
    const validator = noFechaFuturaValidator();
    const today = new Date().toISOString().slice(0, 10);
    const control = new FormControl(today);

    expect(validator(control)).toBeNull();
  });

  it('valida que fecha_retiro sea mayor o igual a fecha_aplicacion (RF-03)', () => {
    const group = new FormGroup(
      {
        fecha_aplicacion: new FormControl('2026-11-20'),
        fecha_retiro: new FormControl('2026-11-18'),
      },
      { validators: fechaRetiroMayorIgualValidator() }
    );

    expect(group.errors).toEqual({ fechaRetiroInvalida: true });

    group.patchValue({ fecha_retiro: '2026-11-25' });
    expect(group.errors).toBeNull();
  });
});
