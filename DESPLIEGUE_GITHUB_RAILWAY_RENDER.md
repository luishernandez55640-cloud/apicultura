# Guía de Despliegue en Línea: GitHub → Railway → Render

Este proyecto (*Apiarios del Valle*) está organizado como monorepo listo para producción sin modificar tu entorno local XAMPP:

```text
proyecto_apiarios/
├── backend/              # API Laravel 13 -> Railway (Docker PHP 8.4 + Apache)
│   ├── Dockerfile
│   ├── .dockerignore
│   ├── railway.json
│   ├── .env.example
│   └── docker/entrypoint.sh
├── frontend/             # SPA Angular 22 -> Render (Static Site)
│   ├── scripts/set-env.mjs
│   └── public/_redirects
├── render.yaml           # Blueprint automático para Render
└── .gitignore            # Bloquea .env, vendor/, node_modules/, dist/, *.sql
```

---

## Paso 1: Subir el repositorio a GitHub

1. Verifica que no existan secretos rastreados (`.gitignore` ya excluye `backend/.env`, `vendor/`, `node_modules/`, `frontend/dist/` y `database/*.sql`).
2. Crea un repositorio **privado** en GitHub (recomendado para sistemas empresariales) y sube el código:

```bash
git add .
git commit -m "chore: preparar proyecto para despliegue GitHub + Railway + Render"
git branch -M main
git remote add origin https://github.com/TU_USUARIO/proyecto_apiarios.git
git push -u origin main
```

---

## Paso 2: Desplegar el Backend (Laravel + Base de Datos) en Railway

1. Entra a [Railway](https://railway.com) → **New Project → Deploy from GitHub Repo** y selecciona `proyecto_apiarios`.
2. En el servicio creado, ve a **Settings → Source → Root Directory** y escribe:
   ```text
   backend
   ```
   *(Railway detectará automáticamente `backend/railway.json` y `backend/Dockerfile`, instalará PHP 8.4 + extensiones MySQL/PostgreSQL + Composer, ejecutará `php artisan migrate --force` y verificará `/up`.)*
3. En el mismo proyecto de Railway, haz clic en **+ New → Database → Add MySQL** (o **PostgreSQL** si prefieres Postgres/Supabase).
4. En **Variables** del servicio `backend`, agrega:

| Variable | Valor |
| :--- | :--- |
| `APP_NAME` | `Apiarios del Valle` |
| `APP_ENV` | `production` |
| `APP_DEBUG` | `false` |
| `APP_KEY` | Genera una con `php artisan key:generate --show` |
| `APP_URL` | `https://TU-BACKEND.up.railway.app` *(en Settings → Networking → Generate Domain)* |
| `JWT_SECRET` | Cadena aleatoria segura de 64 caracteres |
| `DB_CONNECTION` | `mysql` *(o `pgsql` si usas PostgreSQL)* |
| `DB_HOST` | `${{MySQL.MYSQLHOST}}` |
| `DB_PORT` | `${{MySQL.MYSQLPORT}}` |
| `DB_DATABASE` | `${{MySQL.MYSQLDATABASE}}` |
| `DB_USERNAME` | `${{MySQL.MYSQLUSER}}` |
| `DB_PASSWORD` | `${{MySQL.MYSQLPASSWORD}}` |
| `RUN_MIGRATIONS` | `true` |
| `RUN_SEEDER` | `true` *(solo en el primer despliegue para crear usuarios/catálogos iniciales; luego cámbialo a `false`)* |
| `CORS_ALLOWED_ORIGINS` | `https://TU-FRONTEND.onrender.com` *(actualizar al terminar el Paso 3)* |
| `FRONTEND_URL` | `https://TU-FRONTEND.onrender.com` |
| `LOG_CHANNEL` | `stderr` |

5. Copia la URL pública generada por Railway (ejemplo: `https://apiarios-backend.up.railway.app`). Verifica que `https://TU-BACKEND.up.railway.app/up` responda `200 OK`.

---

## Paso 3: Desplegar el Frontend (Angular 22) en Render

### Opción A — Blueprint en 1 clic (Recomendado)
1. Entra a [Render](https://render.com) → **New + → Blueprint** y selecciona tu repositorio de GitHub `proyecto_apiarios`.
2. Render leerá automáticamente `render.yaml` (`rootDir: frontend`, `buildCommand: npm ci && npm run build:render`, `staticPublishPath: dist/frontend/browser`, encabezados de seguridad y reescritura SPA `/* -> /index.html`).
3. Cuando Render te pida la variable `API_URL`, pega la URL de tu backend en Railway:
   ```text
   https://TU-BACKEND.up.railway.app/api
   ```
4. Haz clic en **Apply** y espera a que termine el build.

### Opción B — Manual (Static Site)
Si prefieres crear el Static Site manualmente en Render:
- **Root Directory:** `frontend`
- **Build Command:** `npm ci && npm run build:render`
- **Publish Directory:** `dist/frontend/browser`
- **Environment Variables:** `NODE_VERSION=22` y `API_URL=https://TU-BACKEND.up.railway.app/api`
- **Redirects/Rewrites:** Source `/*` → Destination `/index.html` → Action `Rewrite`

---

## Paso 4: Conectar CORS (Paso final obligatorio)

1. Copia la URL final de tu sitio en Render (ejemplo: `https://apiarios-del-valle-frontend.onrender.com`).
2. Regresa a **Railway → Servicio `backend` → Variables** y actualiza:
   - `CORS_ALLOWED_ORIGINS=https://apiarios-del-valle-frontend.onrender.com`
   - `FRONTEND_URL=https://apiarios-del-valle-frontend.onrender.com`
   - Cambia `RUN_SEEDER=false` después del primer despliegue exitoso.
3. Railway redesplegará en segundos y podrás iniciar sesión desde tu URL de Render.
