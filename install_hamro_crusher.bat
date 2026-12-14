@echo off
setlocal enabledelayedexpansion
title Hamro Crusher Management System - Windows setup

echo ============================================================================
echo   Hamro Crusher Management System
echo   Send your friend this WHOLE folder, not only this file.
echo   They unzip it and double-click install_hamro_crusher.bat.
echo   The first run needs an internet connection.
echo ============================================================================
echo.

set "APP_DIR=%~dp0"
set "DATA_DIR=%LOCALAPPDATA%\HamroCrusher\data"
set "BACKUP_DIR=%LOCALAPPDATA%\HamroCrusher\backups"

if not exist "%APP_DIR%composer.json" goto :missing_folder
if not exist "%APP_DIR%web\index.php" goto :missing_folder
if not exist "%APP_DIR%web\.ht.router.php" goto :missing_folder

if not exist "%DATA_DIR%" mkdir "%DATA_DIR%"
if not exist "%BACKUP_DIR%" mkdir "%BACKUP_DIR%"
if not exist "%DATA_DIR%\private" mkdir "%DATA_DIR%\private"
if not exist "%DATA_DIR%\config-sync" mkdir "%DATA_DIR%\config-sync"

echo [1/6] Checking PHP 8.3 and Composer...
call :refresh_path
set "PHP_EXE="
for /f "delims=" %%P in ('where php 2^>nul') do if not defined PHP_EXE set "PHP_EXE=%%P"
if not defined PHP_EXE (
  echo Installing PHP 8.3. If Windows asks for permission, choose Yes.
  where winget >nul 2>nul || goto :no_winget
  winget install --id PHP.PHP.8.3 -e --disable-interactivity --accept-package-agreements --accept-source-agreements
  call :refresh_path
  for /f "delims=" %%P in ('where php 2^>nul') do if not defined PHP_EXE set "PHP_EXE=%%P"
)
if not defined PHP_EXE call :search_php
if not defined PHP_EXE goto :no_php
for %%D in ("!PHP_EXE!") do set "PATH=%%~dpD;%PATH%"

set "COMPOSER_EXE="
for /f "delims=" %%C in ('where composer 2^>nul') do if not defined COMPOSER_EXE set "COMPOSER_EXE=%%C"
if not defined COMPOSER_EXE (
  echo Installing Composer...
  winget install --id Composer.Composer -e --disable-interactivity --accept-package-agreements --accept-source-agreements
  call :refresh_path
  for %%D in ("!PHP_EXE!") do set "PATH=%%~dpD;%PATH%"
  for /f "delims=" %%C in ('where composer 2^>nul') do if not defined COMPOSER_EXE set "COMPOSER_EXE=%%C"
)
if not defined COMPOSER_EXE goto :no_composer

call :enable_extensions

echo [2/6] Installing the program files...
cd /d "%APP_DIR%"
call "!COMPOSER_EXE!" install --no-interaction --prefer-dist --optimize-autoloader
if errorlevel 1 goto :composer_failed

where node >nul 2>nul
if not errorlevel 1 (
  if exist "%APP_DIR%web\themes\custom\hamro_crusher_pro\package.json" (
    pushd "%APP_DIR%web\themes\custom\hamro_crusher_pro"
    call npm install
    call npm run build
    popd
  )
) else (
  echo Node.js is not installed. The screens are already built, so setup continues.
)

set "CRUSHER_DATA_DIR=%DATA_DIR%"
set "CRUSHER_SQLITE=%DATA_DIR%\hamro_crusher.sqlite"
set "HC_APP_WEB=%APP_DIR%web"
set "HC_PHP=%PHP_EXE%"
attrib -R "%APP_DIR%web\sites\default\settings.php" >nul 2>&1

echo [3/6] Preparing the depot database...
set "FRESH=0"
if not exist "%DATA_DIR%\hamro_crusher.sqlite" set "FRESH=1"
if "!FRESH!"=="1" (
  call "!PHP_EXE!" "%APP_DIR%vendor\drush\drush\drush.php" site:install minimal --site-name="Hamro Crusher Management System" --account-name=admin --account-pass=HamroCrusher@2083 -y
  if errorlevel 1 goto :install_failed
) else (
  echo Existing depot data found. The saved sign-in is unchanged.
)

call "!PHP_EXE!" "%APP_DIR%vendor\drush\drush\drush.php" theme:enable hamro_crusher_pro -y || goto :drush_failed
call "!PHP_EXE!" "%APP_DIR%vendor\drush\drush\drush.php" config:set system.theme default hamro_crusher_pro -y || goto :drush_failed
call "!PHP_EXE!" "%APP_DIR%vendor\drush\drush\drush.php" config:set system.theme admin hamro_crusher_pro -y || goto :drush_failed
call "!PHP_EXE!" "%APP_DIR%vendor\drush\drush\drush.php" en hamro_crusher_core hamro_crusher_weighbridge hamro_crusher_production hamro_crusher_ird_billing hamro_crusher_ota hamro_crusher_extensibility hamro_crusher_trade hamro_crusher_fleet -y || goto :drush_failed
call "!PHP_EXE!" "%APP_DIR%vendor\drush\drush\drush.php" updb -y || goto :drush_failed
call "!PHP_EXE!" "%APP_DIR%vendor\drush\drush\drush.php" hamro-crusher:seed-demo -y || goto :drush_failed
call "!PHP_EXE!" "%APP_DIR%vendor\drush\drush\drush.php" config:set system.site page.front /dashboard -y || goto :drush_failed
call "!PHP_EXE!" "%APP_DIR%vendor\drush\drush\drush.php" config:set system.performance css.preprocess 0 -y || goto :drush_failed
call "!PHP_EXE!" "%APP_DIR%vendor\drush\drush\drush.php" config:set system.performance js.preprocess 0 -y || goto :drush_failed
call "!PHP_EXE!" "%APP_DIR%vendor\drush\drush\drush.php" cr || goto :drush_failed

echo [4/6] Creating the launcher and a desktop shortcut...
call :write_launcher

echo [5/6] Starting Hamro Crusher when Windows signs in...
reg add "HKCU\Software\Microsoft\Windows\CurrentVersion\Run" /v "HamroCrusherManagementSystem" /t REG_SZ /d "wscript.exe \"%LOCALAPPDATA%\HamroCrusher\launch_hamro_crusher.vbs\"" /f >nul

echo [6/6] Opening the dashboard...
call "%LOCALAPPDATA%\HamroCrusher\start_hamro_crusher.bat"

echo.
echo Done.
echo Open: http://127.0.0.1:8899/dashboard
if "!FRESH!"=="1" (
  echo Sign in: admin
  echo Password: HamroCrusher@2083
  echo Change this password after the first sign-in.
) else (
  echo Sign in with the account already saved in this depot.
)
echo A desktop shortcut named "Hamro Crusher" opens it again later.
pause
exit /b 0

:refresh_path
set "SYS_PATH="
set "USER_PATH="
for /f "tokens=2*" %%A in ('reg query "HKLM\SYSTEM\CurrentControlSet\Control\Session Manager\Environment" /v Path 2^>nul') do set "SYS_PATH=%%B"
for /f "tokens=2*" %%A in ('reg query "HKCU\Environment" /v Path 2^>nul') do set "USER_PATH=%%B"
if defined SYS_PATH set "PATH=%SYS_PATH%;%USER_PATH%;%PATH%"
exit /b 0

:search_php
for /f "delims=" %%P in ('dir /s /b "%LOCALAPPDATA%\Microsoft\WinGet\Packages\php.exe" 2^>nul') do if not defined PHP_EXE set "PHP_EXE=%%P"
if not defined PHP_EXE for /f "delims=" %%P in ('dir /s /b "%ProgramFiles%\PHP\php.exe" 2^>nul') do if not defined PHP_EXE set "PHP_EXE=%%P"
if not defined PHP_EXE if exist "C:\php\php.exe" set "PHP_EXE=C:\php\php.exe"
if not defined PHP_EXE if exist "C:\tools\php83\php.exe" set "PHP_EXE=C:\tools\php83\php.exe"
exit /b 0

:enable_extensions
set "PHP_INI="
for /f "delims=" %%I in ('"!PHP_EXE!" -r "echo php_ini_loaded_file();"') do set "PHP_INI=%%I"
if "!PHP_INI!"=="" (
  for %%D in ("!PHP_EXE!") do set "PHP_DIR=%%~dpD"
  if exist "!PHP_DIR!php.ini-production" (
    copy /Y "!PHP_DIR!php.ini-production" "!PHP_DIR!php.ini" >nul
    set "PHP_INI=!PHP_DIR!php.ini"
  )
)
if "!PHP_INI!"=="" (
  for %%D in ("!PHP_EXE!") do set "PHP_DIR=%%~dpD"
  if exist "!PHP_DIR!php.ini-development" (
    copy /Y "!PHP_DIR!php.ini-development" "!PHP_DIR!php.ini" >nul
    set "PHP_INI=!PHP_DIR!php.ini"
  )
)
if not "!PHP_INI!"=="" call :patch_ini
exit /b 0

:patch_ini
powershell -NoProfile -Command "$p = $env:PHP_INI; if (-not $p) { exit 0 }; $t = [IO.File]::ReadAllText($p); foreach ($e in 'pdo_sqlite','sqlite3','gd','mbstring','openssl','zip','fileinfo','curl') { $t = [regex]::Replace($t, '(?m)^;?\s*extension\s*=\s*' + [regex]::Escape($e) + '\s*$', 'extension=' + $e) }; $t = [regex]::Replace($t, '(?m)^;?extension_dir\s*=.*$', 'extension_dir=ext'); [IO.File]::WriteAllText($p, $t)"
exit /b 0

:write_launcher
set "HC_TPL=%TEMP%\hc-start-tpl.bat"
> "%HC_TPL%" echo @echo off
>> "%HC_TPL%" echo set "CRUSHER_DATA_DIR=__DATA__"
>> "%HC_TPL%" echo set "CRUSHER_SQLITE=__DATA__\hamro_crusher.sqlite"
>> "%HC_TPL%" echo netstat -ano ^| findstr ":8899" ^| findstr "LISTENING" ^>nul
>> "%HC_TPL%" echo if errorlevel 1 ^(
>> "%HC_TPL%" echo   start "Hamro Crusher" /D "__WEB__" /MIN "__PHP__" -S 0.0.0.0:8899 .ht.router.php
>> "%HC_TPL%" echo   timeout /t 2 /nobreak ^>nul
>> "%HC_TPL%" echo ^)
>> "%HC_TPL%" echo start "" "http://127.0.0.1:8899/dashboard"
powershell -NoProfile -Command "$t = Get-Content -Raw -LiteralPath $env:HC_TPL; $t = $t.Replace('__DATA__', $env:CRUSHER_DATA_DIR).Replace('__WEB__', $env:HC_APP_WEB).Replace('__PHP__', $env:HC_PHP); $dir = Join-Path $env:LOCALAPPDATA 'HamroCrusher'; New-Item -ItemType Directory -Force -Path $dir | Out-Null; Set-Content -LiteralPath (Join-Path $dir 'start_hamro_crusher.bat') -Value $t -Encoding ASCII"
set "LAUNCHER_VBS=%LOCALAPPDATA%\HamroCrusher\launch_hamro_crusher.vbs"
> "%LAUNCHER_VBS%" echo Set WshShell = CreateObject("WScript.Shell")
>> "%LAUNCHER_VBS%" echo WshShell.Run "cmd /c " ^& Chr(34) ^& "%LOCALAPPDATA%\HamroCrusher\start_hamro_crusher.bat" ^& Chr(34), 0, False
powershell -NoProfile -Command "$s = (New-Object -ComObject WScript.Shell).CreateShortcut((Join-Path ([Environment]::GetFolderPath('Desktop')) 'Hamro Crusher.lnk')); $s.TargetPath = Join-Path $env:LOCALAPPDATA 'HamroCrusher\start_hamro_crusher.bat'; $s.WorkingDirectory = Join-Path $env:LOCALAPPDATA 'HamroCrusher'; $s.WindowStyle = 7; $s.Description = 'Hamro Crusher Management System'; $s.Save()"
exit /b 0

:missing_folder
echo.
echo This installer has to stay inside the Hamro Crusher folder.
echo Zip the whole folder and send that to your friend.
echo They unzip it, then double-click install_hamro_crusher.bat.
pause
exit /b 1

:no_winget
echo.
echo PHP is not installed, and winget was not found.
echo Install "App Installer" from the Microsoft Store, then run this file again.
pause
exit /b 1

:no_php
echo.
echo PHP 8.3 could not be installed. Install PHP 8.3, then run this file again.
pause
exit /b 1

:no_composer
echo.
echo Composer could not be installed. Check the internet connection and run this file again.
pause
exit /b 1

:composer_failed
echo.
echo The program files did not download. Check the internet connection and run this file again.
pause
exit /b 1

:install_failed
echo.
echo The database could not be created. Check the messages above, then run this file again.
del /f /q "%DATA_DIR%\hamro_crusher.sqlite" >nul 2>&1
pause
exit /b 1

:drush_failed
echo.
echo Setup stopped while turning on the depot screens. Run this file again.
pause
exit /b 1
