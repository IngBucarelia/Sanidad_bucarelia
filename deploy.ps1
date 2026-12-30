<#
.SYNOPSIS
    Despliegue manual de Sanidad Bucarelia desde Windows hacia produccion por SSH.

.DESCRIPTION
    1. Verifica que la rama local sea 'main' y no haya cambios sin commitear.
    2. Compila los assets de Vite (panel + PWA) localmente con `npm run build`
       (a menos que se pase -SkipBuild), ya que /public/build esta en .gitignore
       y el hosting compartido no tiene Node.
    3. Sube commits locales a GitHub (git push origin main).
    4. En el servidor ejecuta: git pull --ff-only origin main, composer install
       (solo si se pasa -ForceComposer, ya que vendor/ NO esta versionado en Git),
       migraciones (solo si se pasa -Migrate), roles y permisos (solo si se pasa
       -SeedRoles), el usuario administrador (solo si se pasa -SeedAdmin),
       la limpieza de datos de prueba (solo si se pasa -ClearTestData),
       view:clear y config:clear.
    5. Sube /public/build compilado hacia el servidor via SCP (si no se paso -SkipBuild).

.EXAMPLE
    .\deploy.ps1
    Despliegue rapido (push, build Vite panel+PWA, pull, subida de assets, caches).

.EXAMPLE
    .\deploy.ps1 -SkipBuild
    Despliegue solo de codigo PHP/Blade sin recompilar ni subir /public/build.

.EXAMPLE
    .\deploy.ps1 -ForceComposer
    Instala dependencias de Composer en el servidor (usar si cambio composer.lock).

.EXAMPLE
    .\deploy.ps1 -Migrate
    Ejecuta las migraciones pendientes en produccion.

.EXAMPLE
    .\deploy.ps1 -Migrate -MigrationPath database/migrations/archivo.php
    Ejecuta solo una migracion especifica en produccion.

.EXAMPLE
    .\deploy.ps1 -Migrate -SeedAdmin
    Ejecuta migraciones y crea el administrador definido en el .env del servidor.

.EXAMPLE
    .\deploy.ps1 -Migrate -SeedRoles
    Ejecuta migraciones y registra los permisos y el rol Coordinador inicial.

.EXAMPLE
    .\deploy.ps1 -SkipBuild -ClearTestData
    Conserva usuarios, roles y permisos; elimina todos los datos operativos de prueba.

.EXAMPLE
    .\deploy.ps1 -DryRun
    Muestra los comandos sin ejecutar cambios reales.
#>
[CmdletBinding()]
param(
    [switch]$ForceComposer,
    [switch]$Migrate,
    [switch]$SeedRoles,
    [switch]$SeedAdmin,
    [switch]$ClearTestData,
    [string]$MigrationPath = '',
    [switch]$SkipBuild,
    [switch]$DryRun,
    [string]$KeyPath = (Join-Path $env:USERPROFILE '.ssh\id_rsa_bucarelia')
)

$ErrorActionPreference = 'Stop'

$SshHost = 'bucarelia.com.co'
$SshPort = '2255'
$SshUser = 'bucareli'
$RemotePath = '/home2/bucareli/public_html/sanidad.bucarelia.com.co'
$RemoteTarget = "$SshUser@$SshHost"

function Invoke-Checked {
    param(
        [string]$Description,
        [scriptblock]$Action
    )
    Write-Host "`n==> $Description" -ForegroundColor Cyan
    & $Action
    if ($LASTEXITCODE -ne 0) {
        throw "Fallo el paso: $Description (codigo de salida: $LASTEXITCODE)"
    }
}

$RepoRoot = Split-Path -Parent $MyInvocation.MyCommand.Path
Push-Location $RepoRoot

try {
    # 1. Validaciones de Git local
    $branch = (& git rev-parse --abbrev-ref HEAD).Trim()
    if ($LASTEXITCODE -ne 0) {
        throw 'No se pudo consultar la rama actual de Git.'
    }
    if ($branch -ne 'main') {
        throw "Estas en la rama '$branch'. Cambia a 'main' antes de desplegar."
    }

    $dirty = & git status --porcelain
    if ($dirty) {
        Write-Host $dirty -ForegroundColor Yellow
        throw 'Hay cambios locales sin commitear. Haz commit antes de desplegar.'
    }

    if ($ClearTestData -and -not $DryRun) {
        Write-Warning 'Esta opcion eliminara permanentemente los datos operativos de prueba en produccion.'
        Write-Warning 'Conserva usuarios, roles, permisos y asignaciones. Debes crear una copia de seguridad antes de continuar.'
        $confirmation = Read-Host 'Escribe LIMPIAR para confirmar'

        if ($confirmation -ne 'LIMPIAR') {
            throw 'Limpieza cancelada.'
        }
    }

    # 2. Argumentos SSH y SCP
    $sshOpts = @('-p', $SshPort)
    $scpOpts = @('-P', $SshPort)
    if ($KeyPath -and (Test-Path -LiteralPath $KeyPath)) {
        Write-Host "Usando llave SSH: $KeyPath" -ForegroundColor DarkGray
        $sshOpts += @('-i', $KeyPath)
        $scpOpts += @('-i', $KeyPath)
    }

    # 3. Compilar assets Vite (panel + PWA) localmente
    if (-not $SkipBuild) {
        if ($DryRun) {
            Write-Host '[DryRun] npm run build' -ForegroundColor Yellow
        } else {
            Invoke-Checked -Description 'Compilando assets Vite (panel + PWA)' -Action {
                & npm.cmd run build
            }
        }
    }

    # 4. Subir commits a GitHub
    if ($DryRun) {
        Write-Host '[DryRun] git push origin main' -ForegroundColor Yellow
    } else {
        Invoke-Checked -Description 'Subiendo cambios a GitHub (git push origin main)' -Action {
            & git push origin main
        }
    }

    # 5. Ejecutar actualizacion en el servidor
    $remoteSteps = @(
        "cd $RemotePath",
        'git pull --ff-only origin main'
    )

    if ($ForceComposer) {
        $remoteSteps += 'php ~/composer.phar install --no-dev --optimize-autoloader'
    }

    $remoteSteps += 'php artisan view:clear'
    $remoteSteps += 'php artisan config:clear'

    if ($Migrate) {
        if ($MigrationPath) {
            $remoteSteps += "php artisan migrate --path=$MigrationPath --force"
        } else {
            $remoteSteps += 'php artisan migrate --force'
        }
    }

    if ($SeedAdmin) {
        $remoteSteps += 'php artisan db:seed --class=AdminUserSeeder --force'
    }

    if ($SeedRoles) {
        $remoteSteps += 'php artisan db:seed --class=RolesAndPermissionsSeeder --force'
    }

    if ($ClearTestData) {
        $remoteSteps += 'php artisan production:clear-test-data --force'
    }

    $remoteCommand = $remoteSteps -join ' && '

    if ($DryRun) {
        Write-Host "[DryRun] ssh $($sshOpts -join ' ') $RemoteTarget `"$remoteCommand`"" -ForegroundColor Yellow
    } else {
        Invoke-Checked -Description 'Actualizando produccion via SSH' -Action {
            & ssh.exe @sshOpts $RemoteTarget $remoteCommand
        }
    }

    # 6. Subir /public/build compilado via SCP (ya que no esta en Git y el servidor no tiene Node)
    if (-not $SkipBuild) {
        $localBuildPath = Join-Path $RepoRoot 'public\build'
        if ($DryRun) {
            Write-Host "[DryRun] scp -r $($scpOpts -join ' ') `"$localBuildPath`" `"${RemoteTarget}:${RemotePath}/public/`"" -ForegroundColor Yellow
        } else {
            if (-not (Test-Path -LiteralPath $localBuildPath)) {
                throw "No se encontro el directorio compilado: $localBuildPath"
            }

            Invoke-Checked -Description 'Limpiando public/build anterior en el servidor' -Action {
                & ssh.exe @sshOpts $RemoteTarget "rm -rf $RemotePath/public/build && mkdir -p $RemotePath/public"
            }

            Invoke-Checked -Description 'Subiendo public/build compilado via SCP' -Action {
                & scp.exe -r @scpOpts $localBuildPath "${RemoteTarget}:${RemotePath}/public/"
            }
        }
    }

    Write-Host "`nDespliegue completado correctamente." -ForegroundColor Green
} finally {
    Pop-Location
}
