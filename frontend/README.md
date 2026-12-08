# Arjion · Factor Humano (front)

React 18 + TypeScript con MUI y tema propio (`src/tema/temaFH.ts`: tipografía Inter, índigo, menú lateral en `components/FH/LayoutFH.tsx`). Conserva la base técnica de `compras-arjion-front` (react-dotenv, build), pero ya no sus estilos.
Consume la API `fh-arjion-back`.

## Correr en local

Requisitos: Node 18+ (probado con 22) y la API corriendo (`php artisan serve` en `fh-arjion-back`).

```bash
npm install
cp .env.example .env        # API_URL=http://127.0.0.1:8000/api
npm start                   # http://localhost:3000
```

Para entrar:

- **Usuario y contraseña:** abre `http://localhost:3000` y entra con `fernanda` / `Demo2026` (o `laura`, `mario`, `sofia`, `carlos`, `diana`).
  Quien tiene contraseña temporal ve primero la pantalla "Crea tu contraseña".
- **Como desde Arjion:** abre `http://localhost:3000/?id=<id cifrado>`. El id lo imprime `php artisan fh:token 6` en la API.
- **Atajo de desarrollo:** en la pantalla de entrada, "Modo desarrollo" permite pegar el token o el id cifrado.

Cambia el número de `fh:token` para ver el sistema como otro usuario demo: 6 Factor Humano (todo), 2 director de Sistemas,
3 directora de Finanzas, 4 gerente (su equipo), 5 desarrolladora (solo su expediente).

## Build

```bash
npm run build               # genera build/ y build/env.js con las variables del .env
```

Se publica como sitio estático con *fallback* a `index.html` (rutas de React). `index.html` usa `<base href="/">`
para que `env.js` cargue también en rutas anidadas como `/colaboradores/5`.

## Pantallas

| Ruta | Pantalla | Permiso |
| --- | --- | --- |
| `/inicio` | Tablero por rol: pendientes por autorizar, avance de mi expediente, colaboradores, documentos por vencer, candidatos por dar de alta (FH), accesos rápidos | sesión |
| `/colaboradores` | Padrón con fotos y filtros (búsqueda por varias palabras mientras se escribe; aviso de borradores sin activar; `?estatus=BORRADOR`); exportar a Excel; importar de Excel (plantilla, revisión, importación) | `colaboradores.ver` (exportar: `.exportar`, importar: `.crear`) |
| `/colaboradores/nuevo` | Alta por pasos con adscripción en cascada (empresa, dirección con su director, área); se puede guardar como borrador | `colaboradores.crear` |
| `/colaboradores/:id` | Expediente: foto, acceso al sistema (generar o restablecer contraseña), sueldo vigente, historial y solicitudes de cambio (las autoriza Dirección General), datos generales (en borrador, "Para activar" con proyecto principal), documentos, proyectos, incidencias, CV, cursos y vacunas, horario, jerarquía, bitácora; activar, transferir, dar de baja y solicitud de empleo en PDF. `?tab=cv` abre directo el CV; cada colaborador edita su CV, cursos y foto (autoservicio) | alcance en API |
| `/organigrama` | Árbol de jefe inmediato con búsqueda | `organigrama.ver` |
| `/autorizaciones` | Bandeja para autorizar o rechazar y delegaciones | sesión |
| `/transferencias` | Solicitudes (total o por % del tiempo), detalle con avance de firmas y cancelación | `transferencias.ver` o `.solicitar` |
| `/incidencias` | Home Office, vacaciones e incapacidades del periodo, con estatus de autorización | `incidencias.ver` / `.registrar` / `.equipo` |
| `/requisiciones` | Requisiciones de personal; filtro «Por dar de alta» | `requisiciones.ver` / `.solicitar` / `.atender` |
| `/requisiciones/nueva` | Formato de requisición (el área es la del director; lugar de trabajo libre) | `requisiciones.solicitar` |
| `/requisiciones/:id` | Avance de firmas, candidatos, «Dar de alta» en un paso (notificación + expediente) y PDFs | alcance en API |
| `/correos` | Envío masivo con editor, variables y adjuntos; historial con estatus por destinatario | `correos.enviar` |
| `/catalogos` | Todos los catálogos en una sola pantalla | `catalogos.editar` |
| `/horarios` | Plantillas de horario | `catalogos.editar` |
| `/seguridad` | Matriz de permisos por rol y flujos de autorización | `seguridad.administrar` |

El menú y las rutas se filtran con los permisos que devuelve la API; la API vuelve a validar cada acción y su alcance.

## Estructura

```
src/
  actions/fhApi.ts            cliente HTTP: token, 401 -> pantalla de sesión, upload y descarga
  hooks/useSesion.tsx         entrada con ?id=, sesión, usePermisos()
  hooks/useFh.tsx             useCarga, useCatalogo (con caché), formatos
  routes.tsx                  menú con permisos
  tema/temaFH.ts              colores, tipografía y estilos de todos los componentes MUI
  components/FH/              piezas reutilizables
    Acceso.tsx                cambiar contraseña, credenciales recién generadas y panel "Acceso al sistema" del expediente
    LayoutFH                  menú lateral (colapsable en celular), barra superior y contador de pendientes
    PaginaFH, TablaFH         marco de pantalla y tabla
    Formulario.tsx            campos por configuración, ModalFormulario, Confirmar, Estatus
    Selectores.tsx            catálogo, área en cascada (Empresa › Dirección › Área), buscador de colaboradores (filtrable por permiso)
    camposColaborador.ts      campos del colaborador (alta y edición usan los mismos)
    expediente/               pestañas del expediente
  pages/                      una pantalla por ruta
```

Agregar un catálogo nuevo = una entrada en `CatalogoRegistry` (API) y otra en `CATALOGOS` de `pages/CatalogosPage.tsx`.
