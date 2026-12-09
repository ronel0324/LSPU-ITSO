@echo off
REM ====================================
REM ITSO ML API - Setup Virtual Environment
REM ====================================

echo.
echo ====================================
echo ITSO ML API - Virtual Environment Setup
echo ====================================
echo.
echo This will:
echo   1. Activate virtual environment
echo   2. Install all Python packages
echo.
echo TIME REQUIRED: 30-60 minutes
echo INTERNET: Required
echo.
pause

REM Check if venv exists
if not exist "venv\Scripts\activate.bat" (
    echo ERROR: Virtual environment not found!
    echo Please create it first: python -m venv venv
    pause
    exit /b 1
)

echo.
echo [1/2] Activating virtual environment...
call venv\Scripts\activate.bat
if %errorlevel% neq 0 (
    echo ERROR: Failed to activate venv!
    pause
    exit /b 1
)
echo Virtual environment activated!

echo.
echo [2/2] Installing Python packages...
echo This will take 30-60 minutes, please wait...
echo.
pip install -r requirements.txt

if %errorlevel% equ 0 (
    echo.
    echo ====================================
    echo   SETUP COMPLETE!
    echo ====================================
    echo.
    echo Next steps:
    echo   1. Run: start_ml_api.bat
    echo   2. First run will download AI models (5-10 mins)
    echo   3. After that, works offline forever!
    echo.
) else (
    echo.
    echo ====================================
    echo   SETUP FAILED!
    echo ====================================
    echo.
    echo Please check:
    echo   1. Internet connection
    echo   2. Firewall settings
    echo   3. Try running again
    echo.
)

pause
