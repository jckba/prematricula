param(
    [string] $OutputDirectory = 'build\multicampus-upgrade-final'
)

$ErrorActionPreference = 'Stop'
$root = (Resolve-Path (Join-Path $PSScriptRoot '..')).Path
$output = [System.IO.Path]::GetFullPath((Join-Path $root $OutputDirectory))
$buildRoot = [System.IO.Path]::GetFullPath((Join-Path $root 'build'))

if (-not $output.StartsWith($buildRoot + [System.IO.Path]::DirectorySeparatorChar, [System.StringComparison]::OrdinalIgnoreCase)) {
    throw 'El directorio de salida debe estar dentro del build ignorado por Git.'
}

$release = Join-Path $output 'release'
$private = Join-Path $release 'prematricula'
$public = Join-Path $release 'public_html'
$sql = Join-Path $release 'sql'

if (Test-Path $output) {
    throw 'El directorio de salida ya existe. Indique un directorio nuevo bajo build.'
}
New-Item -ItemType Directory -Path $private,$public,$sql -Force | Out-Null

Push-Location $root
try {
    $phpVersion = & php -r 'echo PHP_VERSION;'
    if ($LASTEXITCODE -ne 0 -or $phpVersion -ne '8.4.1') { throw 'El paquete debe construirse con PHP 8.4.1.' }

    npm.cmd run build
    if ($LASTEXITCODE -ne 0) { throw 'Falló npm run build.' }

    $changed = @(& git diff --name-only develop -- app bootstrap/app.php config database/migrations database/seeders resources/views routes)
    if ($LASTEXITCODE -ne 0) { throw 'No se pudo obtener la lista de cambios de producción.' }
    $untracked = @(& git ls-files --others --exclude-standard)
    if ($LASTEXITCODE -ne 0) { throw 'No se pudo obtener la lista de archivos nuevos.' }
    $changed += $untracked | Where-Object { $_ -match '^(app/|bootstrap/app\.php$|config/|database/(migrations|seeders)/|resources/views/|routes/)' }

    $paths = $changed | Sort-Object -Unique
    if ($paths.Count -eq 0) { throw 'No se encontraron cambios de runtime para empaquetar.' }
    foreach ($relative in $paths) {
        $source = Join-Path $root ($relative -replace '/', [System.IO.Path]::DirectorySeparatorChar)
        if (-not (Test-Path -LiteralPath $source -PathType Leaf)) { continue }
        $destination = Join-Path $private ($relative -replace '/', [System.IO.Path]::DirectorySeparatorChar)
        New-Item -ItemType Directory -Path (Split-Path $destination) -Force | Out-Null
        Copy-Item -LiteralPath $source -Destination $destination
    }

    # Composer needs the full PSR-4 source tree to build the optimized class map.
    $composerStage = Join-Path $output 'composer-stage'
    New-Item -ItemType Directory -Path $composerStage,(Join-Path $composerStage 'database') -Force | Out-Null
    Copy-Item -LiteralPath app -Destination $composerStage -Recurse
    Copy-Item -LiteralPath database/factories,database/seeders -Destination (Join-Path $composerStage 'database') -Recurse
    Copy-Item -LiteralPath composer.json,composer.lock -Destination $composerStage
    Copy-Item -LiteralPath composer.json,composer.lock -Destination $private
    composer --working-dir=$composerStage install --no-dev --prefer-dist --optimize-autoloader --no-interaction --no-progress --no-scripts
    if ($LASTEXITCODE -ne 0) { throw 'Fallo al instalar vendor de produccion.' }
    composer --working-dir=$composerStage check-platform-reqs --no-dev
    if ($LASTEXITCODE -ne 0) { throw 'Vendor de produccion no cumple los requisitos de plataforma.' }

    $locked = Get-Content -LiteralPath composer.lock -Raw | ConvertFrom-Json
    $installed = Get-Content -LiteralPath (Join-Path $composerStage 'vendor/composer/installed.json') -Raw | ConvertFrom-Json
    $expectedPackages = $locked.packages | ForEach-Object { "$($_.name) $($_.version)" } | Sort-Object
    $installedPackages = $installed.packages | ForEach-Object { "$($_.name) $($_.version)" } | Sort-Object
    if ($installed.dev -or (Compare-Object $expectedPackages $installedPackages)) { throw 'Vendor de produccion no coincide con composer.lock.' }
    Move-Item -LiteralPath (Join-Path $composerStage 'vendor') -Destination $private
    if ((Resolve-Path -LiteralPath $composerStage).Path -ne $composerStage) { throw 'Ruta temporal inesperada.' }
    Remove-Item -LiteralPath $composerStage -Recurse -Force

    Copy-Item -LiteralPath (Join-Path $root 'public/build') -Destination (Join-Path $public 'build') -Recurse
    Copy-Item -LiteralPath (Join-Path $root 'scripts/hostinger/preflight-multicampus.sql') -Destination $sql
    Copy-Item -LiteralPath (Join-Path $root 'scripts/hostinger/upgrade-multicampus.sql') -Destination $sql
    Copy-Item -LiteralPath (Join-Path $root 'scripts/hostinger/verify-multicampus.sql') -Destination $sql
    Copy-Item -LiteralPath (Join-Path $root 'docs/DEPLOYMENT_MULTICAMPUS.md') -Destination (Join-Path $release 'DEPLOYMENT.md')
    Copy-Item -LiteralPath (Join-Path $root 'docs/ROLLBACK_MULTICAMPUS.md') -Destination (Join-Path $release 'ROLLBACK.md')

    $included = Get-ChildItem -LiteralPath $release -Recurse -File -Force | ForEach-Object { $_.FullName.Substring($release.Length + 1).Replace('\','/') } | Sort-Object
    $manifest = @('# Upgrade manifest', '', 'Includes multisite runtime changes, Vite assets, SQL and the Composer production distribution built and checked with PHP 8.4.1. Excludes environment files, application keys, development dependencies, database contents, backups, storage, logs, and node_modules.', '', '## Composer production packages', '')
    $manifest += $installedPackages | ForEach-Object { '- ' + $_ }
    $manifest += @('', '## Files', '')
    $manifest += $included | ForEach-Object { '- ' + $_ }
    $manifest | Set-Content -LiteralPath (Join-Path $release 'MANIFEST.md') -Encoding utf8

    $hashes = Get-ChildItem -LiteralPath $release -Recurse -File -Force | Sort-Object FullName | ForEach-Object {
        $relative = $_.FullName.Substring($release.Length + 1).Replace('\','/')
        '{0}  {1}' -f (Get-FileHash -LiteralPath $_.FullName -Algorithm SHA256).Hash.ToLowerInvariant(), $relative
    }
    $hashes | Set-Content -LiteralPath (Join-Path $release 'CHECKSUMS.sha256') -Encoding ascii

    $zipPath = Join-Path $output 'prematricula-multicampus-upgrade.zip'
    Add-Type -AssemblyName System.IO.Compression.FileSystem
    [System.IO.Compression.ZipFile]::CreateFromDirectory($release, $zipPath, [System.IO.Compression.CompressionLevel]::Optimal, $true)
    $archiveHash = Get-FileHash -LiteralPath $zipPath -Algorithm SHA256
    '{0}  {1}' -f $archiveHash.Hash.ToLowerInvariant(), (Split-Path -Leaf $zipPath) | Set-Content -LiteralPath "$zipPath.sha256" -Encoding ascii
    $archiveHash | Select-Object Algorithm,Hash,Path
    Get-Item -LiteralPath $zipPath | Select-Object FullName,Length
}
finally {
    Pop-Location
}
