@echo off
REM Change to the directory where this batch file is located
cd /d "%~dp0"

echo ====================================
echo Starting ITSO ML API (Offline Mode)
echo ====================================
echo.
echo Working directory: %CD%
echo.

REM Activate the virtual environment (checks both venv and venv311)
if exist "venv\Scripts\activate.bat" (
    call venv\Scripts\activate.bat
    echo Virtual environment activated: venv
) else if exist "venv311\Scripts\activate.bat" (
    call venv311\Scripts\activate.bat
    echo Virtual environment activated: venv311
) else (
    echo ERROR: Virtual environment not found!
    echo Please create one first using: python -m venv venv
    pause
    exit /b 1
)
echo.

REM Check if Python is installed
python --version >nul 2>&1
if %errorlevel% neq 0 (
    echo ERROR: Python is not installed or not in PATH!
    echo Please install Python 3.8 or higher first.
    pause
    exit /b 1
)

echo Checking dependencies...
pip show flask >nul 2>&1
if %errorlevel% neq 0 (
    echo.
    echo ERROR: Dependencies not installed!
    echo Please run install_offline.bat first.
    pause
    exit /b 1
)

echo.
echo Starting ML API server...
echo Server will run on: http://localhost:5000
echo Press Ctrl+C to stop the server
echo.
echo ====================================
echo.

REM Suppress Python warnings for cleaner output
set PYTHONWARNINGS=ignore
set TRANSFORMERS_VERBOSITY=error
set TOKENIZERS_PARALLELISM=false

REM Start the ML API
python ml_api_app.py

pause