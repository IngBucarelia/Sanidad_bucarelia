# Instrucciones del proyecto — Sanidad Bucarelia

Estas reglas aplican a todas las fases del proyecto.

## Stack

- Laravel 12
- MySQL
- Blade
- Livewire 4
- Tailwind CSS 4
- Alpine.js (el incluido en Livewire)

> **Excepción — PWA (`/app`):** La PWA para recolectores **no usa Livewire**. Usa Vue 3, Dexie (IndexedDB) y `vite-plugin-pwa`, compilada localmente con `npm run build` como archivos estáticos (sin Node ni SSR en producción), respetando la misma paleta de colores del proyecto.

## Convenciones de desarrollo

- Código, tablas, columnas, rutas y nombres de archivos/clases en inglés.
- Toda la interfaz de usuario en español.
- Validación siempre en el servidor.
- Autorización mediante Policies o permisos; nunca solo ocultando botones en la interfaz.
- Diseño responsive y componentes Blade reutilizables.

## Alcance por fases

- Implementa únicamente lo que pide la fase actual.
- No adelantes funcionalidades de fases futuras.
- No ejecutes comandos que borren datos (`migrate:fresh`, `db:wipe` o equivalentes) sin pedir permiso explícito al usuario.

## Pruebas y cierre de fase

- Las pruebas las realiza el usuario manualmente.
- Al terminar una fase, entrega:
  1. Archivos creados o modificados.
  2. Comandos que el usuario debe ejecutar.
  3. Pendientes o puntos que requieren revisión manual.
- No declares una fase como probada ni afirmes que funciona sin confirmación del usuario.

## Fase 15 — Identidad de la PWA por dispositivo

- El panel administrativo conserva su acceso con usuario y contraseña. No se debe aplicar el flujo móvil al panel.
- La PWA (`/app`) no inicia sesión con usuario y contraseña. Se activa una sola vez por proyecto con QR o código temporal, revocable y limitado en intentos.
- Cada activación entrega al celular un token propio con acceso exclusivo a ese proyecto. Un mismo teléfono conserva conexiones independientes para varios proyectos.
- Si un dispositivo es desactivado, la API rechaza su token y la PWA conserva intacta su cola local.
- Cada proyecto administra un catálogo de trabajadores con cédula única y nombre. La PWA descarga únicamente esos dos datos y valida la cédula sin conexión.
- Todo formulario publicado comienza con las pantallas fijas `start` y `worker_document`. No se pueden eliminar, duplicar ni reordenar.
- La cédula se solicita al abrir la app. Debe poder cambiarse antes de continuar y confirmarse en el formulario.
- Los registros PWA guardan cédula, nombre, dispositivo, versión de app y coordenadas. Si la cédula ya no está activa, el servidor conserva el registro con `needs_review = true`.
- La cola pertenece al celular, no a un usuario. Las migraciones locales de IndexedDB son aditivas y nunca borran registros `draft` ni `pending`.
- Los datos, filtros y exportaciones muestran trabajador y dispositivo, además del usuario histórico cuando exista.
- Esta regla reemplaza cualquier indicación de login PWA con usuario/contraseña de las fases 9 a 12.
