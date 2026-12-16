@echo off
setlocal
chcp 65001 >nul
cd /d "%~dp0"
set "LAB_ROOT=%~dp0"
if not exist "%LAB_ROOT%index.php" goto missing
if not exist "%LAB_ROOT%countries.sql" goto missing
set "PHP_HOME=%LAB_ROOT%.runtime\php"
set "PHP_EXE=%PHP_HOME%\php.exe"
set "CERT_FILE=%LAB_ROOT%.runtime\cacert.pem"
set "PHP_URL=https://downloads.php.net/~windows/releases/archives/php-8.6.0-nts-Win32-vs18-x64.zip"
set "PHP_SHA=d4783fffe1f4ab072600daff1622a7a2df936957a787a338c59e3dbd4d846d98"

if exist "%PHP_EXE%" goto certificates

echo First run: downloading portable PHP from php.net...
powershell -NoProfile -Command "$ErrorActionPreference='Stop'; $runtime=Join-Path $env:LAB_ROOT '.runtime'; New-Item -ItemType Directory -Path $runtime -Force | Out-Null; $zip=Join-Path $runtime 'php.zip'; Invoke-WebRequest -UseBasicParsing -Uri $env:PHP_URL -OutFile $zip; if ((Get-FileHash -Algorithm SHA256 -Path $zip).Hash.ToLowerInvariant() -ne $env:PHP_SHA) { Remove-Item -LiteralPath $zip -Force; throw 'PHP checksum verification failed' }; Expand-Archive -LiteralPath $zip -DestinationPath $env:PHP_HOME -Force; Remove-Item -LiteralPath $zip -Force"
if errorlevel 1 goto failure

:certificates
if exist "%CERT_FILE%" goto launch
echo Downloading HTTPS certificate bundle...
powershell -NoProfile -Command "$ErrorActionPreference='Stop'; Invoke-WebRequest -UseBasicParsing -Uri 'https://curl.se/ca/cacert.pem' -OutFile $env:CERT_FILE"
if errorlevel 1 goto failure

:launch
set "PATH=%PHP_HOME%;%PATH%"
"%PHP_EXE%" -n -d "extension_dir=%PHP_HOME%\ext" -d extension=pdo_sqlite -d extension=curl -d "curl.cainfo=%CERT_FILE%" "%LAB_ROOT%index.php" init
if errorlevel 1 goto failure

echo API: http://localhost:8000/mycountries/v1.1/getcountrieslist
start "" /b powershell -NoProfile -Command "Start-Sleep -Seconds 2; Start-Process 'http://localhost:8000/mycountries/v1.1/getcountrieslist'"
"%PHP_EXE%" -n -d "extension_dir=%PHP_HOME%\ext" -d extension=pdo_sqlite -d extension=curl -d "curl.cainfo=%CERT_FILE%" -S 127.0.0.1:8000 -t "%LAB_ROOT%." "%LAB_ROOT%index.php"
pause
exit /b

:failure
echo Setup failed. Check the Internet connection, API key and Visual C++ runtime.
echo Microsoft Visual C++ Redistributable: https://aka.ms/vc14/vc_redist.x64.exe
pause
exit /b 1


:missing
echo Extract the ENTIRE archive first.
echo index.php, countries.sql and start.bat must be in the same folder.
pause
exit /b 1
