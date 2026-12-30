<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework.

You may also try the [Laravel Bootcamp](https://bootcamp.laravel.com), where you will be guided through building a modern Laravel application from scratch.

If you don't feel like reading, [Laracasts](https://laracasts.com) can help. Laracasts contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

## Laravel Sponsors

We would like to extend our thanks to the following sponsors for funding Laravel development. If you are interested in becoming a sponsor, please visit the [Laravel Partners program](https://partners.laravel.com).

### Premium Partners

- **[Vehikl](https://vehikl.com/)**
- **[Tighten Co.](https://tighten.co)**
- **[WebReinvent](https://webreinvent.com/)**
- **[Kirschbaum Development Group](https://kirschbaumdevelopment.com)**
- **[64 Robots](https://64robots.com)**
- **[Curotec](https://www.curotec.com/services/technologies/laravel/)**
- **[Cyber-Duck](https://cyber-duck.co.uk)**
- **[DevSquad](https://devsquad.com/hire-laravel-developers)**
- **[Jump24](https://jump24.co.uk)**
- **[Redberry](https://redberry.international/laravel/)**
- **[Active Logic](https://activelogic.com)**
- **[byte5](https://byte5.de)**
- **[OP.GG](https://op.gg)**

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).

## Publicación y API

Consulta la [guía de publicación y API v1](docs/api-v1.md) para conocer los permisos, límites y ejemplos de llamadas.

## Usuario administrador en producción

Define estas variables directamente en el archivo `.env` del servidor, sin agregarlas a Git:

```dotenv
ADMIN_EMAIL=admin@example.com
ADMIN_PASSWORD=una-contrasena-segura
```

Para migrar y crear el administrador durante el despliegue, ejecuta:

```powershell
.\deploy.ps1 -Migrate -SeedAdmin
```

Si la base de datos ya está migrada, usa solo:

```powershell
.\deploy.ps1 -SeedAdmin
```

El proceso usa `AdminUserSeeder` después de limpiar la caché de configuración. Si el correo ya existe, el usuario y su contraseña no se modifican.

## Roles y permisos del panel

La cuenta cuyo correo coincide con `ADMIN_EMAIL` conserva acceso total al panel, independientemente del rol asignado. Los demás usuarios reciben únicamente los permisos del rol configurado en **Administración > Roles y permisos**.

La migración registra el catálogo de permisos y mantiene las capacidades de los roles existentes que ya podían editar proyectos. En una instalación nueva, despliega la migración y crea el rol inicial `Coordinador` con:

```powershell
.\deploy.ps1 -Migrate -SeedRoles
```

Si el despliegue de código y la migración ya se hicieron, ejecuta únicamente:

```powershell
.\deploy.ps1 -SkipBuild -SeedRoles
```

Puedes usar `-DryRun` antes del despliegue para comprobar el comando SSH. Ejecutar nuevamente el seeder no reemplaza los permisos personalizados de un rol `Coordinador` existente.

## Limpieza de datos de prueba antes de producción

Cuando las pruebas hayan terminado, el siguiente comando elimina proyectos, registros, reportes, catálogos, trabajadores, dispositivos, activaciones, tokens, sesiones, caché, trabajos pendientes y archivos cargados. Conserva las cuentas de usuarios, los roles, los permisos y sus asignaciones:

```bash
php artisan production:clear-test-data
```

El comando solicita confirmación. Para una ejecución no interactiva, usa la opción `--force` únicamente después de haber creado una copia de seguridad:

```bash
php artisan production:clear-test-data --force
```

Desde Windows puedes ejecutar la limpieza a través del despliegue habitual. Si el código del comando ya está desplegado, usa:

```powershell
.\deploy.ps1 -SkipBuild -ClearTestData
```

El script pedirá que escribas `LIMPIAR` antes de borrar. Para revisar el comando remoto sin ejecutar cambios:

```powershell
.\deploy.ps1 -SkipBuild -ClearTestData -DryRun
```

El comando se limita a la base de datos configurada para esta aplicación. Si existe alguna tabla no reconocida en esa base, o falta una tabla que debe conservarse, se detiene sin borrar datos para obligar a revisar el alcance de la limpieza.
