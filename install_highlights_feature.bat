@echo off
echo ================================================================
echo   ITSO System - Highlighted PDF Feature Installation
echo ================================================================
echo.
echo This script will guide you through installing the new features.
echo.
echo WHAT THIS FEATURE ADDS:
echo  - Downloadable PDF with ML model highlights
echo  - Chairperson/Director highlight editor
echo  - Auto-attach highlighted PDF to reviews
echo.
echo ================================================================
echo.

pause

echo.
echo Step 1: Checking database connection...
echo.
echo Please open phpMyAdmin and follow these steps:
echo.
echo 1. Open your ITSO database (ip_monitoring)
echo 2. Click on the SQL tab
echo 3. Open the file: database_migration_highlights.sql
echo 4. Copy and paste the SQL commands into the query box
echo 5. Click "Go" to execute
echo.
echo This will add 3 new columns to the intellectual_properties table:
echo   - chairperson_highlights (LONGTEXT)
echo   - highlighted_pdf (VARCHAR 255)
echo   - highlights_updated_at (DATETIME)
echo.

pause

echo.
echo Step 2: Verifying file structure...
echo.
echo The following files should be in your root directory:
echo   [✓] generate_highlighted_pdf.php
echo   [✓] highlight_editor.php  
echo   [✓] save_chairperson_highlights.php
echo   [✓] get_chairperson_highlights.php
echo.
echo Modified files:
echo   [✓] admin_includes/table_pending.php (added download button)
echo   [✓] admin_includes/table_ongoing.php (added edit button)
echo   [✓] add_entry.php (added download button on result page)
echo.

pause

echo.
echo Step 3: Testing the installation...
echo.
echo Please test the following:
echo.
echo TEST 1: Download PDF from Pending
echo   1. Log in as Chairperson/Director
echo   2. Go to All Applications - Pending tab
echo   3. Click the checkmark on any application
echo   4. Look for "Download Highlighted PDF" button (green)
echo   5. Click and verify PDF downloads with highlights
echo.
echo TEST 2: Edit Highlights
echo   1. Go to All Applications - Ongoing tab
echo   2. Click the eye icon on any application
echo   3. Look for "Edit Highlights" button (blue)
echo   4. Click to open the highlight editor
echo   5. Click the + button to add a highlight
echo   6. Select some text and add a reason
echo   7. Click "Save All Highlights"
echo.
echo TEST 3: View Combined Highlights
echo   1. After adding custom highlights (Test 2)
echo   2. Download the PDF again
echo   3. Verify you see both:
echo      - Yellow highlights (ML model)
echo      - Blue highlights (your custom marks)
echo.

pause

echo.
echo ================================================================
echo   Installation Guide Complete!
echo ================================================================
echo.
echo For detailed documentation, please read:
echo   HIGHLIGHTED_PDF_FEATURE_README.md
echo.
echo This file contains:
echo   - Complete feature walkthrough
echo   - Usage scenarios
echo   - Troubleshooting guide
echo   - Customization options
echo.
echo If you encounter any issues:
echo   1. Check error_log.txt for PHP errors
echo   2. Verify database migration was successful
echo   3. Ensure you're logged in as Chairperson/Director
echo   4. Clear browser cache and try again
echo.
echo ================================================================
echo   Thank you for using the ITSO System!
echo ================================================================
echo.

pause
