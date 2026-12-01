import { AfterViewInit, Directive, ElementRef, Input, OnDestroy, inject } from '@angular/core';
import DataTable from 'datatables.net-bs5';

@Directive({
  selector: '[appDataTable]',
  standalone: true,
})
export class DataTableDirective implements AfterViewInit, OnDestroy {
  private readonly el = inject(ElementRef<HTMLTableElement>);
  private dtInstance: { destroy: (remove?: boolean) => void } | null = null;
  private timer: ReturnType<typeof setTimeout> | null = null;

  @Input('appDataTable') dataTrigger: unknown;
  @Input() dtPageLength = 8;

  ngAfterViewInit(): void {
    this.timer = setTimeout(() => {
      const table = this.el.nativeElement;
      if (!table || !table.isConnected) return;

      this.dtInstance = new DataTable(table, {
        pageLength: this.dtPageLength,
        lengthMenu: [5, 8, 15, 25, 50],
        order: [],
        language: {
          search: 'Buscar:',
          lengthMenu: 'Mostrar _MENU_ registros',
          info: 'Mostrando _START_ a _END_ de _TOTAL_ registros',
          infoEmpty: 'Sin registros disponibles',
          infoFiltered: '(filtrado de _MAX_ registros)',
          zeroRecords: 'No se encontraron coincidencias',
          emptyTable: 'No hay datos registrados aún',
          paginate: {
            first: 'Inicio',
            last: 'Fin',
            next: 'Siguiente',
            previous: 'Anterior',
          },
        },
      });
    }, 30);
  }

  ngOnDestroy(): void {
    if (this.timer) clearTimeout(this.timer);
    if (this.dtInstance) {
      try {
        this.dtInstance.destroy(true);
      } catch {
        // Ignore if table was already detached
      }
      this.dtInstance = null;
    }
  }
}
