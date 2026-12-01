import { Routes } from '@angular/router';
import { authGuard } from './core/guards/auth.guard';
import { roleGuard } from './core/guards/role.guard';

export const routes: Routes = [
  {
    path: 'login',
    loadComponent: () => import('./features/login/login.component').then((m) => m.LoginComponent),
    data: { section: 'Acceso', title: 'Iniciar Sesión' },
  },
  {
    path: 'privacidad',
    loadComponent: () => import('./features/privacidad/privacidad.component').then((m) => m.PrivacidadComponent),
    data: { section: 'Legal', title: 'Aviso de Privacidad y Derechos ARCO' },
  },
  {
    path: 'dashboard',
    loadComponent: () => import('./features/dashboard/dashboard.component').then((m) => m.DashboardComponent),
    canActivate: [authGuard],
    data: { section: 'General', title: 'Panel Principal' },
  },
  {
    path: 'apiarios',
    loadComponent: () => import('./features/apiarios/apiarios.component').then((m) => m.ApiariosComponent),
    canActivate: [authGuard, roleGuard],
    data: { roles: ['Administrador', 'Apicultor de campo'], section: 'Operación Apícola', title: 'Apiarios y Colmenas' },
  },
  {
    path: 'reinas',
    loadComponent: () => import('./features/reinas/reinas.component').then((m) => m.ReinasComponent),
    canActivate: [authGuard, roleGuard],
    data: { roles: ['Administrador', 'Apicultor de campo'], section: 'Operación Apícola', title: 'Control de Reinas' },
  },
  {
    path: 'inspecciones',
    loadComponent: () => import('./features/inspecciones/inspecciones.component').then((m) => m.InspeccionesComponent),
    canActivate: [authGuard, roleGuard],
    data: { roles: ['Administrador', 'Apicultor de campo'], section: 'Operación Apícola', title: 'Inspecciones de Campo' },
  },
  {
    path: 'medicamentos',
    loadComponent: () => import('./features/medicamentos/medicamentos.component').then((m) => m.MedicamentosComponent),
    canActivate: [authGuard, roleGuard],
    data: { roles: ['Administrador', 'Apicultor de campo'], section: 'Operación Apícola', title: 'Catálogo de Medicamentos' },
  },
  {
    path: 'sanidad',
    loadComponent: () => import('./features/sanidad/sanidad.component').then((m) => m.SanidadComponent),
    canActivate: [authGuard, roleGuard],
    data: { roles: ['Administrador', 'Apicultor de campo'], section: 'Operación Apícola', title: 'Sanidad y Varroa' },
  },
  {
    path: 'alimentacion',
    loadComponent: () => import('./features/alimentacion/alimentacion.component').then((m) => m.AlimentacionComponent),
    canActivate: [authGuard, roleGuard],
    data: { roles: ['Administrador', 'Apicultor de campo'], section: 'Operación Apícola', title: 'Alimentación Suplementaria' },
  },
  {
    path: 'cosechas',
    loadComponent: () => import('./features/cosechas/cosechas.component').then((m) => m.CosechasComponent),
    canActivate: [authGuard, roleGuard],
    data: { roles: ['Administrador', 'Apicultor de campo'], section: 'Operación Apícola', title: 'Cosechas y Rendimiento' },
  },
  {
    path: 'catalogo-insumos',
    loadComponent: () => import('./features/catalogo-insumos/catalogo-insumos.component').then((m) => m.CatalogoInsumosComponent),
    canActivate: [authGuard, roleGuard],
    data: { roles: ['Administrador', 'Apicultor de campo'], section: 'Logística e Inventario', title: 'Catálogo de Insumos' },
  },
  {
    path: 'inventario',
    loadComponent: () => import('./features/inventario/inventario.component').then((m) => m.InventarioComponent),
    canActivate: [authGuard],
    data: { section: 'Logística e Inventario', title: 'Inventario General' },
  },
  {
    path: 'clientes',
    loadComponent: () => import('./features/clientes/clientes.component').then((m) => m.ClientesComponent),
    canActivate: [authGuard, roleGuard],
    data: { roles: ['Administrador', 'Vendedor'], section: 'Área Comercial', title: 'Directorio de Clientes' },
  },
  {
    path: 'ventas',
    loadComponent: () => import('./features/ventas/ventas.component').then((m) => m.VentasComponent),
    canActivate: [authGuard, roleGuard],
    data: { roles: ['Administrador', 'Vendedor'], section: 'Área Comercial', title: 'Punto de Venta y Pedidos' },
  },
  {
    path: 'proveedores',
    loadComponent: () => import('./features/proveedores/proveedores.component').then((m) => m.ProveedoresComponent),
    canActivate: [authGuard, roleGuard],
    data: { roles: ['Administrador'], section: 'Administración', title: 'Proveedores' },
  },
  {
    path: 'gastos',
    loadComponent: () => import('./features/gastos/gastos.component').then((m) => m.GastosComponent),
    canActivate: [authGuard, roleGuard],
    data: { roles: ['Administrador'], section: 'Administración', title: 'Gastos Operativos' },
  },
  {
    path: 'usuarios',
    loadComponent: () => import('./features/usuarios/usuarios.component').then((m) => m.UsuariosComponent),
    canActivate: [authGuard, roleGuard],
    data: { roles: ['Administrador'], section: 'Administración', title: 'Empleados y Usuarios' },
  },
  {
    path: 'reportes-auditoria',
    loadComponent: () => import('./features/reportes-auditoria/reportes-auditoria.component').then((m) => m.ReportesAuditoriaComponent),
    canActivate: [authGuard, roleGuard],
    data: { roles: ['Administrador'], section: 'Administración', title: 'Reportes, Excel y Auditoría' },
  },
  { path: '', redirectTo: 'dashboard', pathMatch: 'full' },
  { path: '**', redirectTo: 'dashboard' },
];
