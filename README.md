# Arjion V12.26 · Módulo de Factor Humano

Un solo proyecto con dos partes:

```
arjion-fh/
├── arjion-fh.code-workspace   ← abrir este archivo en VS Code
├── backend/                   API · Laravel 13 + Sanctum + MySQL 8
└── frontend/                  Front · React 18 + TypeScript (tema propio, menú lateral)
```

Detalles de cada parte: [`backend/README.md`](backend/README.md) y [`frontend/README.md`](frontend/README.md).

## Suite de Arjion (portal)

El front es también la entrada a toda la suite (`suite.arjion.com`, por ahora `https://10.0.8.45/`):

| Ruta | Qué es |
| --- | --- |
| `/` | Login principal (usuarios de Factor Humano) y, ya dentro, el portal con los módulos del usuario |
| `/fh/...` | Factor Humano. Las direcciones viejas (`/colaboradores/5`, `/inicio`...) se redirigen solas |
| `/sgi` | SGI: página de "próximamente" |

Los módulos (Factor Humano, SGI, Sandbox SGI, Tareas, APM y Compras) están en la tabla `fh_modulos` y se
administran en **Factor Humano › Configuración › Accesos a módulos** (permiso `modulos.asignar`, del rol
Administrador de Factor Humano): estado (activo, próximamente u oculto), dirección, acceso general o por persona.
Las apps que reciben `?id=` (Sandbox, Compras, Tareas) se abren con el id de Arjion cifrado con `KEY_SECRET`,
que debe ser la misma clave que la app destino (en el Sandbox, `SGI_ARJION_CLAVE`).

## Requisitos

PHP 8.2+ (con `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `zip`, `gd`), Composer 2, MySQL 8 (o MariaDB 10.6+) y Node 18+.

En Windows, si `composer install` dice que falta `ext-gd` o `ext-zip`, abre tu `php.ini` (`php --ini` dice cuál es)
y quita el `;` de `extension=gd`, `extension=zip` y `extension=fileinfo`. Se usan para Excel, PDF y la foto.

## Arranque en VS Code (Windows)

1. Abre `arjion-fh.code-workspace` (doble clic, o **Archivo › Abrir área de trabajo desde archivo**).
   Acepta instalar las extensiones recomendadas.
2. Crea la base de datos en MySQL:
   ```sql
   CREATE DATABASE fh_arjion CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```
3. **Terminal › Ejecutar tarea… › `1. Preparar todo (instalar dependencias)`**.
   Instala Composer y npm y crea los `.env` de ambos proyectos.
4. En `backend/.env` ajusta `DB_USERNAME`, `DB_PASSWORD` y pon cualquier texto en `KEY_SECRET`
   (para entrar desde el Arjion real debe ser la misma clave que usa Compras).
5. **Ejecutar tarea › `2. API: crear tablas y datos demo`** (borra y vuelve a crear la base).
6. **Ejecutar tarea › `3. Levantar todo (API + Front)`**, o `Ctrl+Shift+B`.
   API en `http://127.0.0.1:8000`, front en `http://localhost:3000`.
7. Abre `http://localhost:3000` y entra con un usuario demo (tabla de abajo), contraseña **`Demo2026`**.
   También puedes usar **Ejecutar tarea › `4. Token de usuario demo`** y pegar el token o el id cifrado
   en "Modo desarrollo" (debajo del formulario de entrada).

| Tarea | Para qué |
| --- | --- |
| `API: pruebas` | 63 pruebas de la API (`Ctrl+Shift+P › Ejecutar tarea de prueba`) |
| `Front: revisar tipos (TypeScript)` | Errores de tipos en el panel de problemas |
| `Front: formatear (Prettier)` | Formato que exige el build |
| `Front: build de producción` | Genera `frontend/build` |
| `API: aplicar transferencias vencidas` | Lo que en el servidor hace el cron diario |

Depuración (**Ejecutar y depurar**): `Front: depurar en Chrome` y `API: escuchar Xdebug` (requiere Xdebug en PHP).

## Traer los datos de Arjion

Con los datos de conexión a `db_dirac` en `backend/.env` (`DB_HOST_ARJION`, `DB_DATABASE_ARJION`,
`DB_USERNAME_ARJION`, `DB_PASSWORD_ARJION`), en una base **sin datos demo**:

```bat
cd backend
php artisan migrate:fresh
php artisan db:seed --class=FhCatalogosBaseSeeder
php artisan fh:migrar-arjion --simular
php artisan fh:migrar-arjion
```

En VS Code son las tareas `5. Arjion: base limpia`, `6. Arjion: ensayo de migración` y `7. Arjion: migrar catálogos y usuarios`.
Migra catálogos, usuarios (con sus contraseñas de Arjion) y su sueldo inicial (suma de los 2 últimos recibos de nómina; el resto de la nómina no se migra).
Después, con una copia de la carpeta `sgi-dirac/archivos` de Arjion, se migran documentos y fotos:
`php artisan fh:migrar-documentos-arjion --origen=C:\ruta\archivos --simular` (tareas `8` y `9`, que leen
`FH_ARCHIVOS_ARJION` del `.env`). El primer administrador de Factor Humano se da con
`php artisan fh:asignar-rol <usuario o correo> ADMIN_FH`. Detalles en
[`backend/README.md` › Migración desde Arjion](backend/README.md#migración-desde-arjion-catálogos-y-usuarios).

## Sin VS Code

```bat
cd backend
composer install
composer run fh:setup
php artisan migrate:fresh --seed
php artisan serve

cd ..\frontend
npm install
npm run setup
npm start
```

## Usuarios demo

Contraseña de todos: `Demo2026`. El número es el que pide la tarea `4. Token de usuario demo`.

| Número | Usuario | Qué ve |
| --- | --- | --- |
| 6 | `fernanda` · Factor Humano | Todo: Excel, requisiciones (candidatos y alta), envío de correos |
| 2 | `mario` · director de Sistemas | Su dirección; registra incidencias, autoriza vacaciones/Home Office de su gente, solicita transferencias (también por %) y requisiciones de su área |
| 3 | `sofia` · directora de Finanzas | Su dirección; autoriza lo que llega a ella |
| 1 | `laura` · directora general | Toda la empresa EMPA; autoriza requisiciones y transferencias |
| 4 | `carlos` · gerente | Él y su equipo; registra vacaciones y Home Office propios y de su equipo |
| 5 | `diana` · desarrolladora | Solo su expediente; su CV y su foto |
