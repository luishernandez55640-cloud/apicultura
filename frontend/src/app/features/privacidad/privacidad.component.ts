import { Component, OnInit, inject, signal } from '@angular/core';
import { CommonModule } from '@angular/common';
import { RouterLink } from '@angular/router';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import Swal from 'sweetalert2';
import { ApiService } from '../../core/services/api.service';
import { AuthService } from '../../core/services/auth.service';
import { AlertService } from '../../core/services/alert.service';
import { SOLO_LETRAS_PATTERN } from '../../core/validators/apicultura.validators';
import { OnlyLettersDirective } from '../../shared/directives/only-letters.directive';
import { DataTableDirective } from '../../shared/directives/data-table.directive';
import { DtReloadDirective } from '../../shared/directives/dt-reload.directive';

@Component({
  selector: 'app-privacidad',
  standalone: true,
  imports: [CommonModule, RouterLink, ReactiveFormsModule, OnlyLettersDirective, DataTableDirective, DtReloadDirective],
  templateUrl: './privacidad.component.html',
  styleUrl: './privacidad.component.scss',
})
export class PrivacidadComponent implements OnInit {
  private readonly fb = inject(FormBuilder);
  private readonly api = inject(ApiService);
  private readonly alert = inject(AlertService);
  readonly auth = inject(AuthService);

  aviso = signal<Record<string, unknown> | null>(null);
  solicitudes = signal<Array<Record<string, unknown>>>([]);

  form = this.fb.nonNullable.group({
    solicitante_nombre: ['', [Validators.required, Validators.minLength(3), Validators.maxLength(150), Validators.pattern(SOLO_LETRAS_PATTERN)]],
    correo_contacto: ['', [Validators.required, Validators.email, Validators.maxLength(150)]],
    tipo_titular: ['Cliente', Validators.required],
    tipo_derecho: ['Acceso', Validators.required],
    descripcion: ['', [Validators.required, Validators.minLength(10), Validators.maxLength(2000)]],
  });

  ngOnInit(): void {
    this.api.getAvisoPrivacidad().subscribe((r) => this.aviso.set(r));
    if (this.auth.hasRole(['Administrador'])) {
      this.cargarSolicitudes();
    }
  }

  cargarSolicitudes(): void {
    this.api.getSolicitudesArco().subscribe((r) => this.solicitudes.set([...r.data]));
  }

  enviarArco(): void {
    if (this.form.invalid) return;
    this.api.crearSolicitudArco(this.form.getRawValue()).subscribe({
      next: (res) => {
        this.alert.success(`${res.message} Folio: ${res.folio} (Límite: ${res.fecha_limite_respuesta})`);
        this.form.reset({
          solicitante_nombre: '',
          correo_contacto: '',
          tipo_titular: 'Cliente',
          tipo_derecho: 'Acceso',
          descripcion: '',
        });
        if (this.auth.hasRole(['Administrador'])) {
          this.cargarSolicitudes();
        }
      },
      error: (err) => {
        const firstErr = Object.values(err.error?.errors || {}).flat()[0] as string | undefined;
        this.alert.error('Error al registrar solicitud ARCO', firstErr || err.error?.message || 'Verifica los campos capturados.');
      },
    });
  }

  private escapeHtml(text: string): string {
    return text.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
  }

  async atender(s: Record<string, unknown>): Promise<void> {
    const id = Number(s['id']);
    const estadoActual = String(s['estado'] || 'Recibida');
    const respuestaActual = String(s['respuesta'] || '');
    const titularSafe = this.escapeHtml(String(s['solicitante_nombre'] || ''));
    const derechoSafe = this.escapeHtml(String(s['tipo_derecho'] || ''));

    const { value: formValues } = await Swal.fire({
      title: `Atender Solicitud ARCO #${id}`,
      html: `
        <div class="text-start">
          <p class="small text-muted mb-2"><strong>Titular:</strong> ${titularSafe} · <strong>Derecho:</strong> ${derechoSafe}</p>
          <label class="form-label fw-semibold small">Nuevo estado</label>
          <select id="swal-arco-estado" class="form-select mb-3">
            <option value="En proceso" ${estadoActual === 'En proceso' ? 'selected' : ''}>En proceso</option>
            <option value="Atendida" ${estadoActual === 'Atendida' ? 'selected' : ''}>Atendida</option>
            <option value="Rechazada" ${estadoActual === 'Rechazada' ? 'selected' : ''}>Rechazada</option>
          </select>
          <label class="form-label fw-semibold small">Respuesta oficial (mín. 5 caracteres)</label>
          <textarea id="swal-arco-resp" class="form-control" rows="3" placeholder="Describe la resolución o acciones realizadas..."></textarea>
        </div>
      `,
      didOpen: () => {
        const textarea = document.getElementById('swal-arco-resp') as HTMLTextAreaElement | null;
        if (textarea) textarea.value = respuestaActual;
      },
      focusConfirm: false,
      showCancelButton: true,
      confirmButtonText: 'Guardar resolución',
      cancelButtonText: 'Cancelar',
      confirmButtonColor: '#d97706',
      preConfirm: () => {
        const estado = (document.getElementById('swal-arco-estado') as HTMLSelectElement).value as
          | 'Recibida'
          | 'En proceso'
          | 'Atendida'
          | 'Rechazada';
        const respuesta = (document.getElementById('swal-arco-resp') as HTMLTextAreaElement).value.trim();
        if (respuesta.length < 5) {
          Swal.showValidationMessage('La respuesta debe tener al menos 5 caracteres.');
          return null;
        }
        return { estado, respuesta };
      },
    });

    if (!formValues) return;

    this.api.atenderSolicitudArco(id, formValues).subscribe({
      next: (res) => {
        this.alert.success(res.message);
        this.cargarSolicitudes();
      },
      error: (err) => this.alert.error('No se pudo actualizar', err.error?.message || 'Error al atender solicitud ARCO.'),
    });
  }
}
