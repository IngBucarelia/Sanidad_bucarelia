# API v1, publicación y dispositivos PWA

En el proyecto, abre **Formulario**, revisa el borrador y selecciona **Publicar**. Se validan el inicio y los problemas detectados en el árbol del flujo; cada publicación conserva una copia del formulario, las opciones, listas, ramas e imágenes. El historial muestra fecha y autor. Los cambios posteriores del borrador no modifican las versiones existentes.

Solo pueden publicar quienes tienen permiso para administrar el formulario. Los proyectos archivados no pueden publicarse ni consultarse en la API. La API muestra únicamente proyectos en los que el usuario está asignado, aunque sea administrador. Un proyecto sin publicar aparece en la lista con `published_version: null`.

El panel administrativo conserva sus usuarios, contraseñas y tokens Bearer de Sanctum. La PWA no usa ese login: una instalación se activa con un QR o código temporal reutilizable y recibe un token Bearer global. El administrador asigna uno o varios proyectos al celular. Desactivar el celular o retirar uno de sus proyectos invalida ese acceso sin borrar su cola local.

Los trabajadores también se administran globalmente por cédula. Cada trabajador puede asignarse a uno o varios proyectos. La PWA conserva en el celular la última cédula seleccionada para no pedirla al recargar o al conectar otro proyecto; también permite cambiarla para celulares compartidos.

Los códigos de activación vencen, pueden revocarse desde **Celulares** y admiten hasta 10 intentos fallidos. La API limita todas las solicitudes a 120 por minuto por dirección IP y permite hasta 100 activaciones exitosas por minuto para códigos reutilizables. Usa HTTPS fuera del entorno local y conserva `APP_DEBUG=false` en producción.

## Preparación

Después de instalar la dependencia y aplicar las migraciones, ajusta la URL base al despliegue. Si el proyecto se sirve en un subdirectorio de XAMPP, conserva ese subdirectorio en la URL. Configura `APP_URL` y el servidor web según el despliegue para generar correctamente las URL de imágenes.

Los siguientes ejemplos usan PowerShell. Sustituye los marcadores por valores reales:

```powershell
$base = 'http://localhost/Sanidad_bucarelia/public/api/v1'
```

## Flujo para la PWA

### 1. Activar un celular

En el módulo **Celulares**, selecciona uno o varios proyectos publicados, configura cuántos celulares podrán usar el código y pulsa **Generar código**. El QR abre `/app?activation=CODIGO`; también se puede escribir manualmente.

```powershell
$body = @{
    code = 'CODIGO'
    installation_id = 'UUID-LOCAL-DEL-CELULAR'
    device_name = 'PWA Android'
    app_version = '1.0.0'
} | ConvertTo-Json
$activation = Invoke-RestMethod -Method Post -Uri "$base/device-activations" -ContentType 'application/json' -Body $body
$headers = @{ Authorization = "Bearer $($activation.token)"; Accept = 'application/json'; 'X-App-Version' = '1.0.0' }
```

El token completo se muestra una sola vez y debe guardarse localmente. La PWA lo reutiliza para todos los proyectos incluidos en la activación. El mismo código puede usarse por diferentes instalaciones hasta completar el límite configurado, entre 1 y 100 celulares; después queda consumido. También debe incluirse dentro de los 15 minutos de vigencia.

Cada celular recibe un token distinto. Cuando el administrador selecciona varios proyectos, una sola activación crea la asignación de todos ellos.

### 2. Consultar el usuario actual

```powershell
Invoke-RestMethod -Method Get -Uri "$base/device" -Headers $headers
```

### 3. Consultar los proyectos asignados

```powershell
Invoke-RestMethod -Method Get -Uri "$base/device/projects" -Headers $headers
```

Cada proyecto incluye `uuid`, nombre, descripción, rol de asignación y número de la última versión publicada. El administrador puede agregar o retirar proyectos desde el módulo **Celulares**.

### 4. Consultar la última versión publicada

```powershell
$projectUuid = 'UUID-DEL-PROYECTO'
$publication = Invoke-RestMethod -Method Get -Uri "$base/device/projects/$projectUuid/published" -Headers $headers
$publication | ConvertTo-Json -Depth 30
```

La respuesta incluye `data.version`, `data.published_at` y `data.definition`. En la definición, `startScreenId` identifica el inicio; cada pantalla incluye `flowId`, `order`, tipo y opciones. Las opciones de listas contienen sus valores congelados; `branch_flow_id` identifica la rama correspondiente. Una opción con imagen incluye `image_id` e `image_url`.

Si no existe una publicación, el proyecto no está asignado, fue eliminado o está archivado, se responde HTTP 404.

### 5. Descargar una imagen publicada

Usa una `image_url` devuelta en la definición y envía el mismo token. La URL identifica también el número de versión y sigue apuntando a esa imagen si se publica otra versión.

```powershell
$imageUrl = 'URL-DE-IMAGEN-DEVUELTA-POR-LA-API'
Invoke-WebRequest -Method Get -Uri $imageUrl -Headers $headers -OutFile 'imagen-publicada'
```

Las imágenes requieren autenticación; abrir la URL sin el encabezado Bearer no permite descargarlas. Las copias publicadas se guardan en el disco privado local y deben incluirse en los respaldos junto con la base de datos.

### 6. Descargar trabajadores de un proyecto

```powershell
$projectUuid = 'UUID-DEL-PROYECTO'
Invoke-RestMethod -Method Get -Uri "$base/device/projects/$projectUuid/workers" -Headers $headers
```

La respuesta solo incluye `document_number` y `name` para los trabajadores activos globalmente y asignados al proyecto. La cédula se valida completamente sin conexión en el celular.

### 7. Subir registros

La PWA envía `POST /api/v1/device/records` como `multipart/form-data` con el UUID, proyecto, versión exacta, respuestas, GPS, cédula, nombre, versión de app y fotos. La operación continúa siendo idempotente por UUID y elimina el registro local solo cuando servidor confirma el registro y todas las fotos. Si la cédula ya no está activa, guarda el registro con «por revisar». Si el dispositivo está desactivado responde 403 y la cola local permanece intacta.

Las pantallas `start` y `worker_document` son las dos primeras de todo formulario publicado. La pantalla de cédula es fija y no forma parte de las respuestas libres.
