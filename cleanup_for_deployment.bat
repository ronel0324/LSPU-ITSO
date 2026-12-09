@echo off
REM ========================================================
REM ITSO_SYSTEMS - Deployment Cleanup Script
REM Removes unnecessary files before deployment
REM ========================================================

echo.
echo ========================================
echo   DEPLOYMENT CLEANUP SCRIPT
echo ========================================
echo.
echo WARNING: This will DELETE files!
echo.
echo Files to be deleted:
echo   - ml_api/venv311/  (saves ~3-4 GB!)
echo   - *_backup_ionicons folders
echo   - Backup PHP files
echo.
echo IMPORTANT: This should be run on a COPY, not your dev folder!
echo.
set /p CONFIRM="Are you sure you want to continue? (YES/no): "

if /I not "%CONFIRM%"=="YES" (
    echo.
    echo Cleanup cancelled. No files were deleted.
    pause
    exit /b 0
)

echo.
echo [1/5] Deleting Python virtual environment...
if exist "ml_api\venv311" (
    rmdir /s /q ml_api\venv311
    echo       Deleted: ml_api\venv311\ (saved ~3-4 GB)
) else (
    echo       Already deleted or not found: ml_api\venv311\
)

echo [2/5] Deleting backup folders...
if exist "admin_includes_backup_ionicons" (
    rmdir /s /q admin_includes_backup_ionicons
    echo       Deleted: admin_includes_backup_ionicons\
) else (
    echo       Not found: admin_includes_backup_ionicons\
)

if exist "user_includes_backup_ionicons" (
    rmdir /s /q user_includes_backup_ionicons
    echo       Deleted: user_includes_backup_ionicons\
) else (
    echo       Not found: user_includes_backup_ionicons\
)

echo [3/5] Deleting backup PHP files...
del /q *_backup_ionicons.php 2>nul
echo       Deleted: *_backup_ionicons.php files

echo [4/5] Deleting .git folder (if exists)...
if exist ".git" (
    rmdir /s /q .git
    echo       Deleted: .git\
) else (
    echo       Not found: .git\
)

echo [5/5] Creating deployment info file...
echo Deployment Package Cleaned: %DATE% %TIME% > DEPLOYMENT_CLEANED.txt
echo This package is ready for deployment >> DEPLOYMENT_CLEANED.txt
echo. >> DEPLOYMENT_CLEANED.txt
echo Removed: >> DEPLOYMENT_CLEANED.txt
echo   - ml_api/venv311/ (virtual environment) >> DEPLOYMENT_CLEANED.txt
echo   - Backup folders and files >> DEPLOYMENT_CLEANED.txt
echo   - Git repository (if existed) >> DEPLOYMENT_CLEANED.txt

echo.
echo ========================================
echo   CLEANUP COMPLETE!
echo ========================================
echo.
echo Deployment package is ready!
echo.
echo Removed files: ~3-4 GB
echo.
echo Next steps:
echo   1. Zip this folder
echo   2. Copy to USB drive
echo   3. Deploy to ITSO server
echo.
echo At ITSO server, create NEW venv:
echo   cd ml_api
echo   python -m venv venv
echo   venv\Scripts\activate
echo   pip install -r requirements.txt
echo.
pause
