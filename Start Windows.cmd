@echo off
setlocal
pushd "%~dp0" || exit /b 1
if not exist "runtime\win32-x64\php.exe" goto missing
if not exist "launch.php" goto missing
set "PATH=%CD%\runtime\win32-x64;%PATH%"
set "PHP_INI_SCAN_DIR=%CD%\runtime\no-extra-ini"
"runtime\win32-x64\php.exe" -c "%CD%\runtime\win32-x64\php.ini" "launch.php" %*
set "DEMO_EXIT=%ERRORLEVEL%"
if not "%DEMO_EXIT%"=="0" pause
popd
exit /b %DEMO_EXIT%
:missing
echo Extract the complete portable ZIP before starting. See START-HERE.txt.
pause
popd
exit /b 1
