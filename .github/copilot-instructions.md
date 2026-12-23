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
