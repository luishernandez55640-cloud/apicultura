import { Component, OnInit, inject, signal } from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { ApiService } from '../../core/services/api.service';
import { AlertService } from '../../core/services/alert.service';
import { Proveedor } from '../../core/models/api.models';
import { DataTableDirective } from '../../shared/directives/data-table.directive';
import { DtReloadDirective } from '../../shared/directives/dt-reload.directive';
import { OnlyLettersDirective } from '../../shared/directives/only-letters.directive';
import { OnlyNumbersDirective } from '../../shared/directives/only-numbers.directive';
import { ExcelImportButtonComponent } from '../../shared/components/excel-import-button.component';
import { NOMBRE_COMERCIAL_PATTERN, TELEFONO_MX_PATTERN } from '../../core/validators/apicultura.validators';

@Component({
  selector: 'app-proveedores',
  standalone: true,
  imports: [CommonModule, ReactiveFormsModule, DataTableDirective, DtReloadDirective, OnlyLettersDirective, OnlyNumbersDirective, ExcelImportButtonComponent],
  templateUrl: './proveedores.component.html',
  styleUrl: './proveedores.component.scss',
})
export class ProveedoresComponent implements OnInit {
  private readonly fb = inject(FormBuilder);
  private readonly api = inject(ApiService);
  private readonly alert = inject(AlertService);

  items = signal<Proveedor[]>([]);
  editingId = signal<number | null>(null);
  showForm = signal(true);

  form = this.fb.nonNullable.group({
    empresa: ['', [Validators.required, Validators.minLength(2), Validators.maxLength(150), Validators.pattern(NOMBRE_COMERCIAL_PATTERN)]],
    telefono: ['', [Validators.required, Validators.pattern(TELEFONO_MX_PATTERN)]],
    correo: ['', [Validators.required, Validators.email, Validators.maxLength(150)]],
    direccion: ['', [Validators.required, Validators.minLength(5), Validators.maxLength(255)]],
    tipo_insumo: ['Cajas' as 'Cajas' | 'Medicamentos' | 'Envases' | 'Azúcar', Validators.required],
  });

  ngOnInit(): void {
    this.cargar();
  }

  cargar(): void {
    this.api.getProveedores().subscribe((r) => this.items.set(r.data));
  }

  guardar(): void {
    if (this.form.invalid) return;
    const id = this.editingId();
    const obs = id
      ? this.api.updateProveedor(id, this.form.getRawValue())
      : this.api.createProveedor(this.form.getRawValue());
    obs.subscribe({
      next: (res) => {
        this.alert.success(res.message);
        this.cancelar();
        this.cargar();
      },
      error: (err) => this.alert.error('Error al guardar proveedor', err.error?.message),
    });
  }

  editar(p: Proveedor): void {
    this.showForm.set(true);
    this.editingId.set(p.id);
    this.form.patchValue(p);
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }

  async eliminar(p: Proveedor): Promise<void> {
    if (!(await this.alert.confirmDelete(`al proveedor "${p.empresa}"`))) return;
    this.api.deleteProveedor(p.id).subscribe({
      next: (res) => {
        this.alert.success(res.message);
        this.cargar();
      },
      error: (err) => this.alert.error('Error al eliminar', err.error?.message),
    });
  }

  cancelar(): void {
    this.editingId.set(null);
    this.form.reset({ empresa: '', telefono: '', correo: '', direccion: '', tipo_insumo: 'Cajas' });
  }

  exportar(endpoint: string, filename: string): void {
    this.api.descargarReporte(endpoint, filename).subscribe({
      next: () => this.alert.success('Reporte descargado', filename),
      error: () => this.alert.error('Error al exportar'),
    });
  }
}
