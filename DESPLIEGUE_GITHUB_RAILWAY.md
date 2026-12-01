# Guía de Despliegue Directo: GitHub + Railway (Listo para Usar)

Este proyecto (**Apiarios del Valle**) está configurado como **servicio unificado full-stack** en la raíz del repositorio para desplegarse directamente en **Railway** desde **GitHub**, sin necesidad de Render ni configuraciones adicionales de CORS.

El `Dockerfile` en la raíz realiza automáticamente una compilación multi-etapa:
1. **Etapa 1 (Node 22):** Compila el frontend **Angular 22 + Bootstrap 5** en modo producción apuntando a `/api` (mismo dominio).
2. **Etapa 2 (PHP 8.4 + Apache):** Instala **Laravel 13**, copia el frontend compilado a `public/`, ajusta el puerto dinámico `$PORT`, ejecuta `php artisan migrate --force` y siembra los usuarios y catálogos iniciales automáticamente si la base de datos está vacía.

---

## Paso 1: Repositorio en GitHub

El código ya está preparado y subido a GitHub:
- Repositorio: `https://github.com/luishernandez55640-cloud/apicultura`
- Rama principal: `main`
- Archivos clave en raíz: `Dockerfile`, `.dockerignore` y `railway.json`

---

## Paso 2: Desplegar en Railway (2 minutos)

1. Entra a [Railway](https://railway.com) e inicia sesión con tu cuenta de GitHub.
2. Haz clic en **New Project → Deploy from GitHub Repo** y selecciona **`apicultura`**.
   - **Importante:** Deja el **Root Directory vacío** (raíz del repositorio). Railway detectará automáticamente `railway.json` y `Dockerfile`.
3. En el mismo proyecto de Railway, haz clic en **+ New → Database → Add MySQL**.
4. Abre el servicio de la aplicación (`apicultura`) → pestaña **Variables** y agrega:

| Variable | Valor |
| :--- | :--- |
| `APP_NAME` | `Apiarios del Valle` |
| `APP_ENV` | `production` |
| `APP_DEBUG` | `false` |
| `APP_KEY` | Genera una clave con `php artisan key:generate --show` (ejemplo: `base64:...`) |
| `JWT_SECRET` | Cadena aleatoria segura de 64 caracteres |
| `DB_CONNECTION` | `mysql` |
| `MYSQL_URL` | `${{MySQL.MYSQL_URL}}` |
| `RUN_MIGRATIONS` | `true` |
| `AUTO_SEED_IF_EMPTY` | `true` |

> **Nota:** `APP_URL`, `FRONTEND_URL` y `CORS_ALLOWED_ORIGINS` se autodetectan automáticamente desde `RAILWAY_PUBLIC_DOMAIN` cuando generas el dominio público.

5. En el servicio de la aplicación, ve a **Settings → Networking → Public Networking → Generate Domain**.
6. Espera a que termine el despliegue (el healthcheck `/up` confirmará que el sistema está en línea).

---

## Paso 3: Acceder y Usar el Sistema

Abre tu dominio generado por Railway (por ejemplo: `https://apicultura-production.up.railway.app`).

En el primer arranque con la base de datos vacía, el sistema crea automáticamente los 3 usuarios iniciales:

| Rol | Usuario | Contraseña | Acceso |
| :--- | :--- | :--- | :--- |
| **Administrador** | `admin` | `Admin1234!` | Acceso total (apiarios, colmenas, ventas, gastos, usuarios, ARCO y auditoría) |
| **Apicultor de campo** | `apicultor` | `Campo1234!` | Apiarios, colmenas, inspecciones, sanidad, alimentación, cosechas e inventario |
| **Vendedor** | `vendedor` | `Ventas1234!` | Dashboard, inventario (lectura), clientes y ventas |

> En despliegues posteriores, `AUTO_SEED_IF_EMPTY=true` detecta que ya existen usuarios y **no vuelve a sembrar ni duplicar datos**.

---

## Variables Opcionales (Correo OTP y Mercado Pago)

Si deseas habilitar recuperación de contraseña por correo o pagos en línea con Mercado Pago, agrega también en **Variables** de Railway:

- **Correo SMTP (Gmail):** `MAIL_MAILER=smtp`, `MAIL_HOST=smtp.gmail.com`, `MAIL_PORT=587`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_ENCRYPTION=tls`, `MAIL_FROM_ADDRESS`
- **Mercado Pago:** `MERCADOPAGO_ACCESS_TOKEN`, `MERCADOPAGO_WEBHOOK_SECRET`, `MERCADOPAGO_SANDBOX=false`
