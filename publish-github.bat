@echo off
chcp 65001 >nul
setlocal
set GIT="C:\Program Files\Git\cmd\git.exe"

echo.
echo  == Publikaciya na GitHub Pages ==
echo.
echo  1. Sozdayte repozitoriy na https://github.com/new
echo     Name: kombiner    Public    bez README i .gitignore
echo.
set /p GHUSER= Vash nick na GitHub: 
if "%GHUSER%"=="" goto :end

echo.
echo  Pushim v https://github.com/%GHUSER%/kombiner ...
%GIT% -C "%~dp0." remote remove origin >nul 2>&1
%GIT% -C "%~dp0." remote add origin https://github.com/%GHUSER%/kombiner.git
%GIT% -C "%~dp0." push -u origin main

echo.
echo  Gotovo. Teper vklyuchite Pages:
echo  https://github.com/%GHUSER%/kombiner/settings/pages
echo  Source: Deploy from a branch / Branch: main / folder /(root) / Save
echo  Cherez 1-2 minuti sayt budet tut:
echo  https://%GHUSER%.github.io/kombiner/
echo.

:end
pause
