@echo off
REM ====================================
REM ITSO ML API - Start Server
REM ====================================

REM Change to the directory where this batch file is located
cd /d "%~dp0"

echo.
echo ====================================
echo Starting ITSO ML API Server
echo ====================================
echo.
echo Working directory: %CD%
echo.

REM Check if virtual environment exists
if not exist "venv\Scripts\activate.bat" (
    echo ERROR: Virtual environment not found!
    echo.
    echo Current location: %CD%
    echo Looking for: %CD%\venv\Scripts\activate.bat
    echo.
    echo Please setup first:
    echo   1. cd %CD%
    echo   2. python -m venv venv
    echo   3. venv\Scripts\activate
    echo   4. pip install -r requirements.txt
    echo.
    pause
    exit /b 1
)

REM Activate virtual environment
call venv\Scripts\activate.bat
echo Virtual environment activated
echo.

REM Start ML API
echo Starting ML API server...
echo Server will run on: http://localhost:5000
echo.
echo Press Ctrl+C to stop the server
echo.
echo ====================================
echo.

REM Suppress warnings for cleaner output
set PYTHONWARNINGS=ignore
set TRANSFORMERS_VERBOSITY=error
set TOKENIZERS_PARALLELISM=false

REM Run the ML API
python ml_api_app.py

pause
