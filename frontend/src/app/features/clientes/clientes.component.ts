import { Component, OnInit, inject, signal } from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { ApiService } from '../../core/services/api.service';
import { AlertService } from '../../core/services/alert.service';
import { AuthService } from '../../core/services/auth.service';
import { Cliente } from '../../core/models/api.models';
import { DataTableDirective } from '../../shared/directives/data-table.directive';
import { DtReloadDirective } from '../../shared/directives/dt-reload.directive';
import { OnlyLettersDirective } from '../../shared/directives/only-letters.directive';
import { OnlyNumbersDirective } from '../../shared/directives/only-numbers.directive';
import { ExcelImportButtonComponent } from '../../shared/components/excel-import-button.component';
import { NOMBRE_COMERCIAL_PATTERN, TELEFONO_MX_PATTERN } from '../../core/validators/apicultura.validators';

@Component({
  selector: 'app-clientes',
  standalone: true,
  imports: [CommonModule, ReactiveFormsModule, DataTableDirective, DtReloadDirective, OnlyLettersDirective, OnlyNumbersDirective, ExcelImportButtonComponent],
  templateUrl: './clientes.component.html',
  styleUrl: './clientes.component.scss',
})
export class ClientesComponent implements OnInit {
  private readonly fb = inject(FormBuilder);
  private readonly api = inject(ApiService);
  private readonly alert = inject(AlertService);
  readonly auth = inject(AuthService);

  clientes = signal<Cliente[]>([]);
  editingId = signal<number | null>(null);
  showForm = signal(true);

  form = this.fb.nonNullable.group({
    nombre: ['', [Validators.required, Validators.minLength(2), Validators.maxLength(150), Validators.pattern(NOMBRE_COMERCIAL_PATTERN)]],
    telefono: ['', [Validators.required, Validators.pattern(TELEFONO_MX_PATTERN)]],
    direccion: ['', [Validators.required, Validators.minLength(5)]],
    tipo_cliente: ['Público general' as Cliente['tipo_cliente'], Validators.required],
    rfc: ['', [Validators.pattern(/^([A-ZÑ&]{3,4}\d{6}[A-Z0-9]{3})?$/i)]],
    regimen_fiscal: [''],
    codigo_postal: ['', [Validators.pattern(/^(\d{5})?$/)]],
    uso_cfdi: [''],
    consentimiento_privacidad: [true, Validators.requiredTrue],
  });

  ngOnInit(): void {
    this.cargar();
  }

  cargar(): void {
    this.api.getClientes().subscribe((res) => this.clientes.set([...res.data]));
  }

  guardar(): void {
    if (this.form.invalid) return;
    const id = this.editingId();
    const raw = this.form.getRawValue();
    const payload: Partial<Cliente> = {
      ...raw,
      rfc: raw.rfc ? raw.rfc.trim().toUpperCase() : null,
      regimen_fiscal: raw.regimen_fiscal || null,
      codigo_postal: raw.codigo_postal || null,
      uso_cfdi: raw.uso_cfdi || null,
    };
    const obs = id ? this.api.updateCliente(id, payload) : this.api.createCliente(payload);
    obs.subscribe({
      next: (res) => {
        this.alert.success(res.message);
        this.cancelar();
        this.cargar();
      },
      error: (err) => this.alert.error('Error al guardar cliente', err.error?.message),
    });
  }

  editar(c: Cliente): void {
    this.showForm.set(true);
    this.editingId.set(c.id);
    this.form.patchValue({
      nombre: c.nombre,
      telefono: c.telefono,
      direccion: c.direccion,
      tipo_cliente: c.tipo_cliente,
      rfc: c.rfc || '',
      regimen_fiscal: c.regimen_fiscal || '',
      codigo_postal: c.codigo_postal || '',
      uso_cfdi: c.uso_cfdi || '',
      consentimiento_privacidad: true,
    });
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }

  async eliminar(c: Cliente): Promise<void> {
    if (!(await this.alert.confirmDelete(`al cliente "${c.nombre}"`))) return;
    this.api.deleteCliente(c.id).subscribe({
      next: (res) => {
        this.alert.success(res.message);
        this.cargar();
      },
      error: (err) => this.alert.error('Error al eliminar', err.error?.message),
    });
  }

  cancelar(): void {
    this.editingId.set(null);
    this.form.reset({
      nombre: '',
      telefono: '',
      direccion: '',
      tipo_cliente: 'Público general',
      rfc: '',
      regimen_fiscal: '',
      codigo_postal: '',
      uso_cfdi: '',
      consentimiento_privacidad: true,
    });
  }

  exportar(endpoint: string, filename: string): void {
    this.api.descargarReporte(endpoint, filename).subscribe({
      next: () => this.alert.success('Reporte descargado', filename),
      error: () => this.alert.error('Error al exportar'),
    });
  }
}
