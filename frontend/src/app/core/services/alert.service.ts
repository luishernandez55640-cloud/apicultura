import { Injectable } from '@angular/core';
import Swal from 'sweetalert2';

@Injectable({ providedIn: 'root' })
export class AlertService {
  private readonly toast = Swal.mixin({
    toast: true,
    position: 'top-end',
    showConfirmButton: false,
    timer: 3200,
    timerProgressBar: true,
  });

  success(title: string, text?: string): void {
    this.toast.fire({ icon: 'success', title, text });
  }

  error(title: string, text?: string): void {
    Swal.fire({
      icon: 'error',
      title,
      text: text || 'Verifique los datos ingresados o intente nuevamente.',
      confirmButtonColor: '#0f172a',
      confirmButtonText: 'Entendido',
    });
  }

  warning(title: string, text?: string): void {
    this.toast.fire({ icon: 'warning', title, text });
  }

  async confirmDelete(entidad: string, detalle = ''): Promise<boolean> {
    const result = await Swal.fire({
      title: `¿Eliminar ${entidad}?`,
      text: detalle || 'Esta acción no se puede deshacer.',
      icon: 'warning',
      showCancelButton: true,
      confirmButtonColor: '#dc2626',
      cancelButtonColor: '#64748b',
      confirmButtonText: 'Sí, eliminar',
      cancelButtonText: 'Cancelar',
      reverseButtons: true,
    });
    return result.isConfirmed;
  }

  async confirmAction(title: string, text: string, confirmText = 'Confirmar'): Promise<boolean> {
    const result = await Swal.fire({
      title,
      text,
      icon: 'question',
      showCancelButton: true,
      confirmButtonColor: '#d97706',
      cancelButtonColor: '#64748b',
      confirmButtonText: confirmText,
      cancelButtonText: 'Cancelar',
      reverseButtons: true,
    });
    return result.isConfirmed;
  }
}
