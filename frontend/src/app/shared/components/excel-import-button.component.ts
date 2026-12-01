import { Component, ElementRef, ViewChild, inject, input, output, signal } from '@angular/core';
import { CommonModule } from '@angular/common';
import Swal from 'sweetalert2';
import { ApiService } from '../../core/services/api.service';
import { AlertService } from '../../core/services/alert.service';

export type ModuloImportacion = 'apiarios' | 'colmenas' | 'catalogo' | 'clientes' | 'proveedores';

@Component({
  selector: 'app-excel-import-button',
  standalone: true,
  imports: [CommonModule],
  template: `
    <div class="btn-group btn-group-sm">
      <button
        type="button"
        class="btn btn-outline-primary"
        [disabled]="cargando()"
        (click)="fileInput.click()"
        title="Importar registros desde archivo Excel (.xlsx / .csv)"
      >
        <i class="bi" [class.bi-upload]="!cargando()" [class.bi-hourglass-split]="cargando()"></i>
        {{ cargando() ? ' Importando...' : ' Importar Excel' }}
      </button>
      <button
        type="button"
        class="btn btn-outline-secondary"
        (click)="descargarPlantilla()"
        title="Descargar plantilla Excel con el formato correcto"
      >
        <i class="bi bi-file-earmark-arrow-down"></i> Plantilla
      </button>
      <input
        #fileInput
        type="file"
        class="d-none"
        accept=".xlsx,.xls,.csv"
        (change)="onFileSelected($event)"
      />
    </div>
  `,
})
export class ExcelImportButtonComponent {
  @ViewChild('fileInput') fileInput?: ElementRef<HTMLInputElement>;

  private readonly api = inject(ApiService);
  private readonly alert = inject(AlertService);

  modulo = input.required<ModuloImportacion>();
  imported = output<void>();
  cargando = signal(false);

  descargarPlantilla(): void {
    this.api.descargarPlantillaExcel(this.modulo()).subscribe({
      next: () => this.alert.success('Plantilla Excel descargada', `plantilla_${this.modulo()}.xlsx`),
      error: () => this.alert.error('No se pudo descargar la plantilla'),
    });
  }

  onFileSelected(event: Event): void {
    const inputEl = event.target as HTMLInputElement;
    const file = inputEl.files?.[0];
    if (!file) return;

    this.cargando.set(true);
    this.api.importarExcel(this.modulo(), file).subscribe({
      next: (res) => {
        this.cargando.set(false);
        inputEl.value = '';
        if (res.errores.length === 0) {
          this.alert.success('Importación exitosa', res.message);
        } else {
          const esc = (t: string) => t.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
          const listHtml = res.errores.map((e) => `<li>${esc(e)}</li>`).join('');
          void Swal.fire({
            icon: res.importados > 0 ? 'warning' : 'error',
            title: res.message,
            html: `<ul class="text-start small mb-0" style="max-height:220px;overflow:auto;">${listHtml}</ul>`,
            confirmButtonColor: '#d97706',
          });
        }
        if (res.importados > 0) {
          this.imported.emit();
        }
      },
      error: (err) => {
        this.cargando.set(false);
        inputEl.value = '';
        this.alert.error('Error al importar Excel', err.error?.message || 'Verifica que el archivo sea .xlsx o .csv válido.');
      },
    });
  }
}
