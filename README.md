# Sistema de Gestión Apícola (Apiarios del Valle)

Aplicación web empresarial **MVC + API REST** construida con **Laravel 13** (Backend) y **Angular 22 + Bootstrap 5** (Frontend SPA modular) para el manejo integral de apiarios, colmenas, inspecciones, sanidad, inventario, producción, ventas, gastos y cumplimiento legal mexicano (LFPDPPP / CPF).

---

## 1. Requisitos del Entorno Local
- **PHP** >= 8.3 (con extensiones `pdo_mysql`, `pdo_sqlite`, `mbstring`, `openssl`)
- **Composer** >= 2.7
- **Node.js** >= 20 y **npm** >= 10
- **MySQL** (XAMPP) o **SQLite** (preconfigurado para arranque inmediato)

---

## 2. Ejecución en Entorno Local

### A. Backend (Laravel API)
```powershell
cd C:\xampp\htdocs\proyecto_apiarios\backend

# 1. (Opcional) Configurar MySQL en .env usando .env.example como plantilla
# DB_CONNECTION=mysql, DB_DATABASE=apiarios_db, DB_USERNAME=root, DB_PASSWORD=

# 2. Ejecutar migraciones y datos semilla (usuarios, apiarios, alertas RN-02 y RN-03)
php artisan migrate:fresh --seed

# 3. Levantar servidor API en http://127.0.0.1:8000
php artisan serve
```

### B. Frontend (Angular + Bootstrap SPA)
```powershell
cd C:\xampp\htdocs\proyecto_apiarios\frontend

# Levantar servidor de desarrollo en http://localhost:4200
npm start
```

### C. Credenciales Semilla (Entorno Local)
| Rol | Usuario | Contraseña | Alcance |
|---|---|---|---|
| `Administrador` | `admin` | `Admin1234!` | Acceso completo (incluye gastos, proveedores, usuarios, ARCO y bitácora de auditoría) |
| `Apicultor de campo` | `apicultor` | `Campo1234!` | Apiarios, colmenas, inspecciones, sanidad, alimentación, cosechas, catálogo e inventario |
| `Vendedor` | `vendedor` | `Ventas1234!` | Dashboard, inventario (lectura), clientes y ventas |

---

## 3. Ejecución de Pruebas Automatizadas (Seguridad y Reglas de Negocio)
```powershell
# Backend (PHPUnit: 13 pruebas, 50 aserciones)
cd C:\xampp\htdocs\proyecto_apiarios\backend
php artisan test

# Frontend (Vitest / Angular Unit Tests)
cd C:\xampp\htdocs\proyecto_apiarios\frontend
npm test -- --watch=false
```

---

## 4. Lista de Verificación para Despliegue a Producción
1. Configurar `.env` de producción basado en `backend/.env.example`:
   - `APP_ENV=production`
   - `APP_DEBUG=false`
   - `JWT_SECRET` con clave aleatoria de >= 64 caracteres
   - `CORS_ALLOWED_ORIGINS` apuntando únicamente al dominio HTTPS del frontend
   - `BCRYPT_ROUNDS=12`
2. Optimizar caché de Laravel:
   ```bash
   php artisan config:cache
   php artisan route:cache
   php artisan migrate --force
   ```
3. Compilar el SPA de Angular para producción:
   ```bash
   cd frontend
   npm run build
   ```
   Publicar el contenido de `frontend/dist/frontend/browser` detrás de Nginx/Apache con TLS 1.2/1.3 (HTTPS obligatorio para activar HSTS).
"# apicultura" 
