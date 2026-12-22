# Windows portable demo, no system service or global configuration.
[CmdletBinding()]
param([ValidateSet('start','stop','test','status')][string]$Action='start')
$ErrorActionPreference='Stop'
Set-Location (Split-Path $PSScriptRoot -Parent)
$base=Join-Path $PWD 'work'
$mysql="$base/mariadb-11.4.14-winx64/bin"
$php="$base/php/php.exe"
$site="$base/wordpress"
$port=18472
$dbPort=13472

function Find-LocalProcess($name,$executable) {
    $record="$base/$name.pid"
    if (Test-Path $record) {
        $p=Get-Process -Id ([int](Get-Content $record)) -ErrorAction SilentlyContinue
        if ($p -and $p.Path -eq [IO.Path]::GetFullPath($executable)) { return $p }
    }
}
function Start-LocalProcess($name,$exe,$arguments) {
    $p=Start-Process -FilePath $exe -ArgumentList $arguments -WindowStyle Hidden -PassThru -RedirectStandardOutput "$base/$name.out" -RedirectStandardError "$base/$name.err"
    Set-Content "$base/$name.pid" $p.Id
    return $p
}
function Confirm-FreePort($number) {
    $listener=[Net.Sockets.TcpListener]::new([Net.IPAddress]::Loopback,$number)
    try { $listener.Start() } finally { $listener.Stop() }
}
function Get-PinnedArchive($name,$url,$digest,$destination) {
    $archive="$base/cache/$name"
    if (!(Test-Path $archive)) {
        curl.exe -fsSL --retry 2 --max-time 240 $url -o "$archive.part"
        if ($LASTEXITCODE -and $name -like 'php-*') {
            curl.exe -fsSL --retry 2 --max-time 240 "https://downloads.php.net/~windows/releases/archives/$name" -o "$archive.part"
        }
        if ($LASTEXITCODE) {throw "Download failed for $name"}
        Move-Item -LiteralPath "$archive.part" -Destination $archive
    }
    if ((Get-FileHash $archive).Hash -ne $digest) {throw "Invalid SHA-256 for $name"}
    tar.exe -xf $archive -C $destination
    if ($LASTEXITCODE) {throw "Extraction failed for $name"}
}
function New-LocalPassword {
    $bytes=New-Object byte[] 24
    $rng=[Security.Cryptography.RandomNumberGenerator]::Create()
    $rng.GetBytes($bytes)
    $rng.Dispose()
    return [BitConverter]::ToString($bytes).Replace('-','')
}

$db=Find-LocalProcess 'database' "$mysql/mariadbd.exe"
$http=Find-LocalProcess 'http' $php
if ($Action -eq 'status') {
    Write-Output "Web running: $([bool]$http). Database running: $([bool]$db)."
    return
}
if ($Action -eq 'stop') {
    if ($http) { Stop-Process -InputObject $http; $http.WaitForExit() }
    if ($db) {
        & "$mysql/mariadb-admin.exe" "--defaults-file=$base/client.ini" shutdown
        if ($LASTEXITCODE) {throw 'Database shutdown failed'}
        $db.WaitForExit()
    }
    return
}
if ($Action -eq 'test') {
    if (!$db -or !$http) {throw 'Start the demo first.'}
    & $php tests/domain.php
    if ($LASTEXITCODE) {throw 'Domain checks failed'}
    & $php tests/integration.php
    if ($LASTEXITCODE) {throw 'Integration checks failed'}
    return
}
New-Item -ItemType Directory -Force "$base/cache","$base/php" | Out-Null
if (!(Test-Path $php)) {
    $name='php-8.4.29-nts-Win32-vs17-x64.zip'
    Get-PinnedArchive $name "https://downloads.php.net/~windows/releases/$name" 'ed349675f2a8d34dd19867285465ee594e24157c4969c1fe7538366892f0eaa6' "$base/php"
}
if (!(Test-Path "$mysql/mariadbd.exe")) {
    $name='mariadb-11.4.14-winx64.zip'
    Get-PinnedArchive $name "https://archive.mariadb.org/mariadb-11.4.14/winx64-packages/$name" '9d9b410eb7b65f6616f29d933d76ee90cf7af4ba179a2d437e0f09f5bf6650df' $base
}
if (!(Test-Path "$site/wp-load.php")) {
    Get-PinnedArchive 'wordpress-7.2.zip' 'https://downloads.wordpress.org/release/wordpress-7.2.zip' '1c2cc8b25bf47aedc0bf5efcdd3188280cadab326ef40f2f90f84940517889a7' $base
}
@"
extension_dir="$base/php/ext"
extension=mysqli
extension=mbstring
extension=openssl
extension=zip
extension=fileinfo
extension=gd
extension=exif
date.timezone=UTC
display_errors=Off
log_errors=Off
memory_limit=256M
"@ | Set-Content "$base/php/php.ini" -Encoding ASCII
if (!(Test-Path "$base/client.ini")) {
    $secret=New-LocalPassword
    @"
[client]
host=127.0.0.1
protocol=tcp
port=$dbPort
user=root
password=$secret
"@ | Set-Content "$base/client.ini" -Encoding ASCII
    New-LocalPassword | Set-Content "$base/admin.txt" -Encoding ASCII
}
if (!$db) {
    Confirm-FreePort $dbPort
    if (!(Test-Path "$base/data/mysql")) {
        $secret=((Select-String '^password=' "$base/client.ini").Line -split '=')[1]
        & "$mysql/mariadb-install-db.exe" "--datadir=$base/data" "--port=$dbPort" "--password=$secret" > "$base/init.out"
        if ($LASTEXITCODE) {throw 'Database initialization failed'}
    }
    $db=Start-LocalProcess 'database' "$mysql/mariadbd.exe" "--no-defaults --datadir=""$base/data"" --bind-address=127.0.0.1 --port=$dbPort --console"
    for ($i=0; $i -lt 60; $i++) {
        if ($db.HasExited) {throw 'MariaDB exited. See work/database.err.'}
        & "$mysql/mariadb-admin.exe" "--defaults-file=$base/client.ini" --silent ping 2>$null | Out-Null
        if (!$LASTEXITCODE) {break}
        Start-Sleep -Milliseconds 250
    }
    if ($LASTEXITCODE) {throw 'Database did not start'}
}
python scripts/build.py
if ($LASTEXITCODE) {throw 'Package build failed'}
if ($http) { Stop-Process -InputObject $http; $http.WaitForExit() }
Confirm-FreePort $port
& $php scripts/install.php
if ($LASTEXITCODE) {throw 'Local installation failed'}
& $php scripts/seed.php
if ($LASTEXITCODE) {throw 'Seed failed'}
$http=Start-LocalProcess 'http' $php "-S 127.0.0.1:$port -t ""$site"""
Start-Sleep -Milliseconds 500
if ($http.HasExited) {throw 'PHP server did not start'}
$response=Invoke-WebRequest -UseBasicParsing "http://127.0.0.1:$port/"
if ($response.Content -notmatch 'data-bookflow') {throw 'Shortcode missing'}
Write-Output "BookFlow  http://127.0.0.1:$port/   Staff: studio (password in work/admin.txt)"
