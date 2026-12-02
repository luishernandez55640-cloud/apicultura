import { AbstractControl, AsyncValidatorFn, ValidationErrors, ValidatorFn } from '@angular/forms';
import { map, catchError, of } from 'rxjs';
import { ApiService } from '../services/api.service';

// Patrones de validación reutilizables (RG-03: espejados exactamente en Laravel)
export const SOLO_LETRAS_PATTERN = /^[A-Za-zÁÉÍÓÚáéíóúÑñÜü\s.\-]+$/;
export const NOMBRE_COMERCIAL_PATTERN = /^[A-Za-zÁÉÍÓÚáéíóúÑñÜü\s.&\-]+$/;
export const FLORA_PATTERN = /^[A-Za-zÁÉÍÓÚáéíóúÑñÜü\s,\/\-]+$/;
export const TELEFONO_MX_PATTERN = /^\d{3}-?\d{3}-?\d{4}$/;
export const USUARIO_PATTERN = /^[A-Za-z0-9_\-]+$/;
export const SOLO_ENTEROS_PATTERN = /^\d+$/;
export const PASSWORD_SEGURA_PATTERN = /^(?=.*[A-Za-z])(?=.*\d).{8,}$/;
export const PASSWORD_EMPRESARIAL_PATTERN = /^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[^A-Za-z0-9]).{8,128}$/;

export function noWhitespaceOnlyValidator(minTrimmedLength = 1): ValidatorFn {
  return (control: AbstractControl): ValidationErrors | null => {
    const raw = String(control.value ?? '');
    if (raw.length === 0) return null; // handled by Validators.required
    const trimmed = raw.trim();
    if (trimmed.length < minTrimmedLength) {
      return { whitespaceOnly: true };
    }
    return null;
  };
}

export function noControlCharsValidator(): ValidatorFn {
  return (control: AbstractControl): ValidationErrors | null => {
    const raw = String(control.value ?? '');
    if (!raw) return null;
    return /[\x00-\x1F\x7F]/.test(raw) ? { invalidChars: true } : null;
  };
}

export function noFechaFuturaValidator(): ValidatorFn {
  return (control: AbstractControl): ValidationErrors | null => {
    if (!control.value) return null;
    const hoy = new Date().toISOString().slice(0, 10);
    return control.value > hoy ? { fechaFutura: true } : null;
  };
}

export function fechaRetiroMayorIgualValidator(
  campoInicio = 'fecha_aplicacion',
  campoFin = 'fecha_retiro'
): ValidatorFn {
  return (group: AbstractControl): ValidationErrors | null => {
    const inicio = group.get(campoInicio)?.value;
    const fin = group.get(campoFin)?.value;
    if (!inicio || !fin) return null;
    return fin < inicio ? { fechaRetiroInvalida: true } : null;
  };
}

export function passwordsMatchValidator(
  campoPass = 'password',
  campoConfirm = 'password_confirmation'
): ValidatorFn {
  return (group: AbstractControl): ValidationErrors | null => {
    const pass = group.get(campoPass)?.value;
    const confirm = group.get(campoConfirm)?.value;
    if (!pass || !confirm) return null;
    return pass !== confirm ? { passwordsMismatch: true } : null;
  };
}

export function referenciaPagoRequeridaValidator(): ValidatorFn {
  return (group: AbstractControl): ValidationErrors | null => {
    const estado = group.get('estado_pagos')?.value;
    if (estado !== 'Pagado') {
      return null;
    }
    const metodo = group.get('metodo_pago')?.value;
    const ref = (group.get('referencia_pago')?.value || '').trim();
    const requierenRef = ['Transferencia bancaria', 'Tarjeta de crédito/débito', 'PayPal', 'OXXO / Depósito'];
    if (requierenRef.includes(metodo) && !ref) {
      return { referenciaRequerida: true };
    }
    return null;
  };
}

export function apiarioNombreUnicoValidator(api: ApiService, excludeId?: () => number | null): AsyncValidatorFn {
  return (control: AbstractControl) => {
    const val = (control.value || '').trim().toLowerCase();
    if (!val || val.length < 3) return of(null);
    return api.getApiarios(val).pipe(
      map((res) => {
        const currentId = excludeId ? excludeId() : null;
        const exists = res.data.some(
          (a) => a.nombre.trim().toLowerCase() === val && a.id !== currentId
        );
        return exists ? { nombreDuplicado: true } : null;
      }),
      catchError(() => of(null))
    );
  };
}
