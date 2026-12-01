import { Component, OnInit, inject, signal } from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { ApiService } from '../../core/services/api.service';
import { AlertService } from '../../core/services/alert.service';
import { RolUsuario, Usuario } from '../../core/models/api.models';
import {
  PASSWORD_SEGURA_PATTERN,
  SOLO_LETRAS_PATTERN,
  TELEFONO_MX_PATTERN,
  USUARIO_PATTERN,
} from '../../core/validators/apicultura.validators';
import { OnlyLettersDirective } from '../../shared/directives/only-letters.directive';
import { OnlyNumbersDirective } from '../../shared/directives/only-numbers.directive';
import { DataTableDirective } from '../../shared/directives/data-table.directive';
import { DtReloadDirective } from '../../shared/directives/dt-reload.directive';

@Component({
  selector: 'app-usuarios',
  standalone: true,
  imports: [CommonModule, ReactiveFormsModule, OnlyLettersDirective, OnlyNumbersDirective, DataTableDirective, DtReloadDirective],
  templateUrl: './usuarios.component.html',
  styleUrl: './usuarios.component.scss',
})
export class UsuariosComponent implements OnInit {
  private readonly fb = inject(FormBuilder);
  private readonly api = inject(ApiService);
  private readonly alert = inject(AlertService);

  items = signal<Usuario[]>([]);
  editingId = signal<number | null>(null);

  form = this.fb.nonNullable.group({
    nombre: ['', [Validators.required, Validators.minLength(3), Validators.maxLength(150), Validators.pattern(SOLO_LETRAS_PATTERN)]],
    email: ['', [Validators.required, Validators.email, Validators.maxLength(150)]],
    telefono: ['', [Validators.required, Validators.pattern(TELEFONO_MX_PATTERN)]],
    usuario: ['', [Validators.required, Validators.minLength(3), Validators.maxLength(60), Validators.pattern(USUARIO_PATTERN)]],
    password: ['', [Validators.required, Validators.minLength(8), Validators.pattern(PASSWORD_SEGURA_PATTERN)]],
    rol: ['Apicultor de campo' as RolUsuario, Validators.required],
  });

  ngOnInit(): void {
    this.cargar();
  }

  cargar(): void {
    this.api.getUsuarios().subscribe((r) => this.items.set([...r.data]));
  }

  editar(u: Usuario): void {
    this.editingId.set(u.id);
    this.form.get('password')?.setValidators([Validators.minLength(8), Validators.pattern(PASSWORD_SEGURA_PATTERN)]);
    this.form.get('password')?.updateValueAndValidity();
    this.form.get('usuario')?.disable();
    this.form.patchValue({
      nombre: u.nombre,
      email: u.email || '',
      telefono: u.telefono || '',
      usuario: u.usuario,
      password: '',
      rol: u.rol,
    });
  }

  cancelar(): void {
    this.editingId.set(null);
    this.form.get('usuario')?.enable();
    this.form.get('password')?.setValidators([Validators.required, Validators.minLength(8), Validators.pattern(PASSWORD_SEGURA_PATTERN)]);
    this.form.get('password')?.updateValueAndValidity();
    this.form.reset({ nombre: '', email: '', telefono: '', usuario: '', password: '', rol: 'Apicultor de campo' });
  }

  guardar(): void {
    if (this.form.invalid) return;
    const id = this.editingId();
    const raw = this.form.getRawValue();
    const payload: Record<string, unknown> = id
      ? {
          nombre: raw.nombre,
          email: raw.email,
          telefono: raw.telefono,
          rol: raw.rol,
          ...(raw.password ? { password: raw.password } : {}),
        }
      : raw;

    const obs = id ? this.api.updateUsuario(id, payload) : this.api.createUsuario(payload);
    obs.subscribe({
      next: (res) => {
        this.alert.success(res.message);
        this.cancelar();
        this.cargar();
      },
      error: (err) => {
        const firstErr = Object.values(err.error?.errors || {}).flat()[0] as string | undefined;
        this.alert.error('Error de validación', firstErr || err.error?.message || 'Error al guardar usuario.');
      },
    });
  }

  toggleEstado(u: Usuario): void {
    const estado = u.estado === 'Activo' ? 'Inactivo' : 'Activo';
    this.api.updateUsuario(u.id, { estado }).subscribe({
      next: () => {
        this.alert.success(`Usuario ${estado.toLowerCase()}`);
        this.cargar();
      },
      error: (err) => this.alert.error('Operación no permitida', err.error?.message),
    });
  }
}
