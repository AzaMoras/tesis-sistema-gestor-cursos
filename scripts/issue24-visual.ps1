$ErrorActionPreference = 'Stop'
$raiz = (Resolve-Path -LiteralPath (Join-Path $PSScriptRoot '..')).Path
$puerto = [System.Net.Sockets.TcpListener]::new([System.Net.IPAddress]::Loopback, 8024)
$puerto.ExclusiveAddressUse = $true
try {
    $puerto.Start()
} catch {
    throw 'El puerto 8024 no esta disponible. Cierra el servidor visual anterior.'
} finally {
    $puerto.Stop()
}
if ((Test-Path -LiteralPath (Join-Path $raiz 'public/hot')) -and
    -not (Test-Path -LiteralPath (Join-Path $raiz 'public/build/manifest.json'))) {
    throw 'El archivo public/hot requiere un manifest de Vite compilado para esta prueba.'
}

$entorno = Join-Path ([System.IO.Path]::GetTempPath()) ('aula-issue24-' + [guid]::NewGuid().ToString('N'))
New-Item -ItemType Directory -Path $entorno | Out-Null
New-Item -ItemType File -Path (Join-Path $entorno 'visual.sqlite') | Out-Null
$variables = @{
    ISSUE24_VISUAL_DIR = $entorno
    ISSUE24_VISUAL_KEY = php -r 'echo base64_encode(random_bytes(32));'
    APP_ENV = 'testing'
    APP_CONFIG_CACHE = Join-Path $entorno 'config.php'
    APP_ROUTES_CACHE = Join-Path $entorno 'routes.php'
    APP_EVENTS_CACHE = Join-Path $entorno 'events.php'
    APP_SERVICES_CACHE = Join-Path $entorno 'services.php'
    APP_PACKAGES_CACHE = Join-Path $entorno 'packages.php'
}

$anteriores = @{}
try {
    foreach ($nombre in $variables.Keys) {
        $anteriores[$nombre] = [Environment]::GetEnvironmentVariable($nombre, 'Process')
        [Environment]::SetEnvironmentVariable($nombre, $variables[$nombre], 'Process')
    }
    $router = Join-Path $PSScriptRoot 'issue24-visual.php'
    php $router
    if ($LASTEXITCODE -ne 0 -or -not (Test-Path -LiteralPath (Join-Path $entorno 'listo'))) {
        throw 'Error al preparar el entorno visual.'
    }

    php -S 127.0.0.1:8024 -t (Join-Path $raiz 'public') $router
    if ($LASTEXITCODE -ne 0) { throw 'Error al iniciar el servidor visual.' }
} finally {
    foreach ($nombre in $anteriores.Keys) {
        [Environment]::SetEnvironmentVariable($nombre, $anteriores[$nombre], 'Process')
    }
    Write-Host "Directorio temporal de la revisión: $entorno"
}
