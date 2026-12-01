import { Component, OnInit, inject, signal } from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { ApiService } from '../../core/services/api.service';
import { AuthService } from '../../core/services/auth.service';
import { AlertService } from '../../core/services/alert.service';
import { CatalogoInsumo } from '../../core/models/api.models';
import { OnlyLettersDirective } from '../../shared/directives/only-letters.directive';
import { DataTableDirective } from '../../shared/directives/data-table.directive';
import { DtReloadDirective } from '../../shared/directives/dt-reload.directive';
import { ExcelImportButtonComponent } from '../../shared/components/excel-import-button.component';
import { SOLO_LETRAS_PATTERN } from '../../core/validators/apicultura.validators';

@Component({
  selector: 'app-catalogo-insumos',
  standalone: true,
  imports: [CommonModule, ReactiveFormsModule, OnlyLettersDirective, DataTableDirective, DtReloadDirective, ExcelImportButtonComponent],
  templateUrl: './catalogo-insumos.component.html',
  styleUrl: './catalogo-insumos.component.scss',
})
export class CatalogoInsumosComponent implements OnInit {
  private readonly fb = inject(FormBuilder);
  private readonly api = inject(ApiService);
  private readonly alert = inject(AlertService);
  readonly auth = inject(AuthService);

  items = signal<CatalogoInsumo[]>([]);
  editingId = signal<number | null>(null);
  showForm = signal(true);

  form = this.fb.nonNullable.group({
    nombre: ['', [Validators.required, Validators.minLength(2), Validators.maxLength(150), Validators.pattern(SOLO_LETRAS_PATTERN)]],
    categoria: ['Insumo' as 'Material' | 'Insumo' | 'Producto Terminado', Validators.required],
    unidad_medida: ['Kg', [Validators.required, Validators.pattern(SOLO_LETRAS_PATTERN)]],
    precio_referencia: [0, [Validators.required, Validators.min(0)]],
    cantidad_inicial: [0, [Validators.required, Validators.min(0)]],
    stock_minimo: [5, [Validators.required, Validators.min(0)]],
  });

  ngOnInit(): void {
    this.cargar();
  }

  cargar(): void {
    this.api.getCatalogo().subscribe((res) => this.items.set([...res.data]));
  }

  editar(item: CatalogoInsumo): void {
    this.showForm.set(true);
    this.editingId.set(item.id);
    this.form.patchValue({
      nombre: item.nombre,
      categoria: item.categoria,
      unidad_medida: item.unidad_medida,
      precio_referencia: item.precio_referencia,
    });
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }

  cancelar(): void {
    this.editingId.set(null);
    this.form.reset({ nombre: '', categoria: 'Insumo', unidad_medida: 'Kg', precio_referencia: 0, cantidad_inicial: 0, stock_minimo: 5 });
  }

  guardar(): void {
    if (this.form.invalid) return;
    const id = this.editingId();
    const obs = id
      ? this.api.updateCatalogo(id, this.form.getRawValue())
      : this.api.createCatalogo(this.form.getRawValue());

    obs.subscribe({
      next: (res) => {
        this.alert.success(res.message);
        this.cancelar();
        this.cargar();
      },
      error: (err) => this.alert.error('Error al guardar artículo', err.error?.message),
    });
  }

  async eliminar(item: CatalogoInsumo): Promise<void> {
    if (!(await this.alert.confirmDelete(`el artículo "${item.nombre}"`))) return;
    this.api.deleteCatalogo(item.id).subscribe({
      next: (res) => {
        this.alert.success(res.message);
        this.cargar();
      },
      error: (err) => this.alert.error('No se pudo eliminar', err.error?.message),
    });
  }

  exportar(endpoint: string, filename: string): void {
    this.api.descargarReporte(endpoint, filename).subscribe({
      next: () => this.alert.success('Reporte descargado', filename),
      error: () => this.alert.error('Error al exportar'),
    });
  }
}
