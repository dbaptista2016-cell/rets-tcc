@echo off
rem Inicia o RETS: sobe o MariaDB (se ainda nao estiver rodando), prepara o
rem banco e abre o servidor embutido do PHP em http://localhost:8000
chcp 65001 >nul
cd /d "%~dp0"

set "PHP=C:\xampp\php\php.exe"
set "MARIADB=C:\mariadb\mariadb-11.8.9-winx64"

tasklist /FI "IMAGENAME eq mysqld.exe" | find /I "mysqld.exe" >nul
if errorlevel 1 (
    echo Iniciando o MariaDB...
    start "MariaDB" /min "%MARIADB%\bin\mysqld.exe" --datadir="%MARIADB%\data" --port=3306
)

"%PHP%" database\instalar.php
if errorlevel 1 (
    echo.
    echo Falha ao preparar o banco. Veja a mensagem acima.
    pause
    exit /b 1
)

echo.
echo RETS rodando em http://localhost:8000  (Ctrl+C para parar)
start "" http://localhost:8000
"%PHP%" -d upload_max_filesize=110M -d post_max_size=120M -d memory_limit=256M -S localhost:8000 -t public
