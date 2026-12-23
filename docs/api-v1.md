# API v1 y publicación

En el proyecto, abre **Formulario**, revisa el borrador y selecciona **Publicar**. Se validan el inicio y los problemas detectados en el árbol del flujo; cada publicación conserva una copia del formulario, las opciones, listas, ramas e imágenes. El historial muestra fecha y autor. Los cambios posteriores del borrador no modifican las versiones existentes.

Solo pueden publicar quienes tienen permiso para administrar el formulario. Los proyectos archivados no pueden publicarse ni consultarse en la API. La API muestra únicamente proyectos en los que el usuario está asignado, aunque sea administrador. Un proyecto sin publicar aparece en la lista con `published_version: null`.

La autenticación usa tokens Bearer de Sanctum. Cada usuario puede revocar sus tokens en **Tokens de API** del panel. Al desactivar o eliminar un usuario se revocan sus tokens; mientras esté inactivo tampoco puede iniciar sesión. No compartas tokens ni los incluyas en URL. Usa HTTPS fuera del entorno local y conserva `APP_DEBUG=false` en producción.

La API limita todas las solicitudes a 120 por minuto por dirección IP y el inicio de sesión a 5 por minuto por dirección IP, incluidos intentos exitosos. El límite se aplica a todos los dispositivos que comparten una IP. Las respuestas de error contienen `message` en español; las de validación pueden incluir `errors`. El límite devuelve HTTP 429 y el encabezado `Retry-After`.

## Preparación

Después de instalar la dependencia y aplicar las migraciones, ajusta la URL base al despliegue. Si el proyecto se sirve en un subdirectorio de XAMPP, conserva ese subdirectorio en la URL. Configura `APP_URL` y el servidor web según el despliegue para generar correctamente las URL de imágenes.

Los siguientes ejemplos usan PowerShell. Sustituye los marcadores por valores reales:

```powershell
$base = 'http://localhost/Sanidad_bucarelia/public/api/v1'
```

### 1. Iniciar sesión

```powershell
$body = @{
    email = 'usuario@ejemplo.com'
    password = 'CONTRASEÑA'
    device_name = 'Dispositivo de campo'
} | ConvertTo-Json
$login = Invoke-RestMethod -Method Post -Uri "$base/login" -ContentType 'application/json' -Body $body
$headers = @{ Authorization = "Bearer $($login.token)"; Accept = 'application/json' }
```

La respuesta contiene `token_type` y `token`. El token completo se muestra solo al crearlo.

### 2. Consultar el usuario actual

```powershell
Invoke-RestMethod -Method Get -Uri "$base/user" -Headers $headers
```

### 3. Consultar proyectos asignados

```powershell
Invoke-RestMethod -Method Get -Uri "$base/projects" -Headers $headers
```

Cada proyecto incluye `uuid`, nombre, descripción, rol de asignación y número de la última versión publicada.

### 4. Consultar la última versión publicada

```powershell
$projectUuid = 'UUID-DEL-PROYECTO'
$publication = Invoke-RestMethod -Method Get -Uri "$base/projects/$projectUuid/published" -Headers $headers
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

### 6. Cerrar sesión

```powershell
Invoke-RestMethod -Method Post -Uri "$base/logout" -Headers $headers
```

Se revoca únicamente el token utilizado en esta solicitud. Para revocar otro dispositivo, usa el panel.
