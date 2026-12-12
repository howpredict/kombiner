@echo off
chcp 65001 >nul
setlocal
set GIT="C:\Program Files\Git\cmd\git.exe"
cd /d "%~dp0"

echo.
echo  Zakryvayu sayt: stavit zaglushku "skoro otkrytie"...
copy /y zaglushka.html index.html >nul
%GIT% add -A
%GIT% -c user.name="Fermersky Rynok 66" -c user.email="kombiner66@users.noreply.github.com" commit -m "Sait zakryt: zaglushka" >nul 2>&1
%GIT% push
echo.
echo  Gotovo. Cherez 1-2 minuti vmesto sayta budet zaglushka.
pause
