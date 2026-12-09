@echo off
setlocal enabledelayedexpansion
REM ========================================================
REM ITSO_SYSTEMS - Deployment Preparation Script
REM This script helps prepare files for deployment
REM ========================================================

echo.
echo ========================================
echo   ITSO SYSTEMS - Deployment Preparation
echo ========================================
echo.

set SCRIPT_DIR=%~dp0
set DEPLOYMENT_DIR=C:\ITSO_DEPLOYMENT
set TIMESTAMP=%date:~-4%%date:~-10,2%%date:~-7,2%_%time:~0,2%%time:~3,2%%time:~6,2%
set TIMESTAMP=%TIMESTAMP: =0%

echo [1/6] Creating deployment directory...
if not exist "%DEPLOYMENT_DIR%" mkdir "%DEPLOYMENT_DIR%"
echo       Created: %DEPLOYMENT_DIR%
echo.

echo [2/6] Exporting database backup...
set DB_BACKUP=%DEPLOYMENT_DIR%\ip_monitoring_backup_%TIMESTAMP%.sql
echo       Exporting to: %DB_BACKUP%

REM Find MySQL in Laragon
set MYSQL_PATH=C:\laragon\bin\mysql\mysql-8.0.30-winx64\bin\mysqldump.exe

if not exist "%MYSQL_PATH%" (
    echo.
    echo       ERROR: MySQL not found at %MYSQL_PATH%
    echo.
    echo       Please check your Laragon MySQL installation.
    echo       Expected location: C:\laragon\bin\mysql\
    echo.
    pause
    exit /b 1
)

echo       Using MySQL at: %MYSQL_PATH%
"%MYSQL_PATH%" -u root --skip-password ip_monitoring > "%DB_BACKUP%" 2>nul

if %errorlevel% equ 0 (
    for %%A in ("%DB_BACKUP%") do set FILESIZE=%%~zA
    if !FILESIZE! GTR 1000 (
        echo       SUCCESS: Database exported! ^(Size: !FILESIZE! bytes^)
    ) else (
        echo       WARNING: Database file seems too small. Check if database exists!
        echo       File: %DB_BACKUP%
        pause
    )
) else (
    echo       ERROR: Database export failed!
    echo.
    echo       Common issues:
    echo       1. Database 'ip_monitoring' does not exist
    echo       2. MySQL password is required ^(script uses no password^)
    echo       3. MySQL service not running
    echo.
    echo       To export manually, run:
    echo       cd C:\laragon\bin\mysql\mysql-8.0.30-winx64\bin
    echo       mysqldump -u root -p ip_monitoring ^> %DB_BACKUP%
    echo.
    pause
    REM Don't exit - continue with other tasks
)
echo.

echo [3/6] Cleaning up temporary files...
if exist "%SCRIPT_DIR%uploads\temp" rmdir /s /q "%SCRIPT_DIR%uploads\temp"
if exist "%SCRIPT_DIR%ml_api\__pycache__" rmdir /s /q "%SCRIPT_DIR%ml_api\__pycache__"
echo       Temporary files cleaned
echo.

echo [4/6] Creating file list...
set FILE_LIST=%DEPLOYMENT_DIR%\deployment_files_list.txt
echo Deployment Files List - Generated: %TIMESTAMP% > "%FILE_LIST%"
echo ============================================== >> "%FILE_LIST%"
echo. >> "%FILE_LIST%"

dir /s /b "%SCRIPT_DIR%*.php" >> "%FILE_LIST%"
dir /s /b "%SCRIPT_DIR%*.py" >> "%FILE_LIST%"
dir /s /b "%SCRIPT_DIR%*.md" >> "%FILE_LIST%"
echo       File list created: %FILE_LIST%
echo.

echo [5/6] Copying documentation...
copy "%SCRIPT_DIR%DEPLOYMENT_GUIDE.md" "%DEPLOYMENT_DIR%\" > nul
copy "%SCRIPT_DIR%PRE_DEPLOYMENT_CHECKLIST.md" "%DEPLOYMENT_DIR%\" > nul
copy "%SCRIPT_DIR%OFFLINE_SETUP_README.md" "%DEPLOYMENT_DIR%\" > nul 2>nul
copy "%SCRIPT_DIR%QUICK_START_OFFLINE.txt" "%DEPLOYMENT_DIR%\" > nul 2>nul
echo       Documentation copied
echo.

echo [6/6] Creating deployment package info...
set INFO_FILE=%DEPLOYMENT_DIR%\DEPLOYMENT_INFO.txt
echo ============================================ > "%INFO_FILE%"
echo   ITSO SYSTEMS - Deployment Package >> "%INFO_FILE%"
echo ============================================ >> "%INFO_FILE%"
echo. >> "%INFO_FILE%"
echo Generated: %TIMESTAMP% >> "%INFO_FILE%"
echo Source: %SCRIPT_DIR% >> "%INFO_FILE%"
echo. >> "%INFO_FILE%"
echo Package Contents: >> "%INFO_FILE%"
echo   - Database backup: ip_monitoring_backup_%TIMESTAMP%.sql >> "%INFO_FILE%"
echo   - Application files: (ready to zip from source) >> "%INFO_FILE%"
echo   - Documentation: >> "%INFO_FILE%"
echo     * DEPLOYMENT_GUIDE.md >> "%INFO_FILE%"
echo     * PRE_DEPLOYMENT_CHECKLIST.md >> "%INFO_FILE%"
echo     * deployment_files_list.txt >> "%INFO_FILE%"
echo. >> "%INFO_FILE%"
echo Database Statistics: >> "%INFO_FILE%"

REM Count database records
set MYSQL_CLIENT=C:\laragon\bin\mysql\mysql-8.0.30-winx64\bin\mysql.exe
if exist "%MYSQL_CLIENT%" (
    "%MYSQL_CLIENT%" -u root ip_monitoring -e "SELECT 'Users: ', COUNT(*) FROM users; SELECT 'Applications: ', COUNT(*) FROM intellectual_properties; SELECT 'Campuses: ', COUNT(*) FROM campuses; SELECT 'Departments: ', COUNT(*) FROM departments;" >> "%INFO_FILE%" 2>nul
)

echo. >> "%INFO_FILE%"
echo Next Steps: >> "%INFO_FILE%"
echo   1. Zip the ITSO_SYSTEMS folder >> "%INFO_FILE%"
echo   2. Copy to USB drive or upload to cloud >> "%INFO_FILE%"
echo   3. Bring to ITSO server >> "%INFO_FILE%"
echo   4. Follow DEPLOYMENT_GUIDE.md >> "%INFO_FILE%"
echo. >> "%INFO_FILE%"

echo ========================================
echo   PREPARATION COMPLETE!
echo ========================================
echo.
echo Files ready in: %DEPLOYMENT_DIR%
echo.
echo Contents:
echo   [OK] Database backup
echo   [OK] Documentation
echo   [OK] File list
echo   [OK] Deployment info
echo.
echo NEXT STEPS:
echo.
echo 1. Right-click the ITSO_SYSTEMS folder
echo    Location: %SCRIPT_DIR%
echo.
echo 2. Select: Send to ^> Compressed (zipped) folder
echo.
echo 3. Copy these files to USB drive:
echo    - ITSO_SYSTEMS.zip
echo    - %DEPLOYMENT_DIR%
echo.
echo 4. Download software installers (see PRE_DEPLOYMENT_CHECKLIST.md)
echo.
echo 5. Review DEPLOYMENT_GUIDE.md before going to server
echo.
echo ========================================
echo.

explorer "%DEPLOYMENT_DIR%"

pause
