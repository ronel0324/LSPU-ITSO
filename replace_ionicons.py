"""
Replace all ionicons with Font Awesome icons for 100% offline capability
"""
import os
import re
from pathlib import Path

# Icon mapping: ionicons -> Font Awesome
ICON_MAP = {
    'home-outline': 'fa-home',
    'home': 'fa-home',
    'person-outline': 'fa-user',
    'person': 'fa-user',
    'person-circle-outline': 'fa-user-circle',
    'person-circle': 'fa-user-circle',
    'trash-outline': 'fa-trash',
    'trash-bin-outline': 'fa-trash-alt',
    'trash': 'fa-trash',
    'create': 'fa-edit',
    'create-outline': 'fa-edit',
    'eye': 'fa-eye',
    'eye-outline': 'fa-eye',
    'close-outline': 'fa-times',
    'close': 'fa-times',
    'send-outline': 'fa-paper-plane',
    'send': 'fa-paper-plane',
    'notifications-outline': 'fa-bell',
    'notifications': 'fa-bell',
    'alert-circle-outline': 'fa-exclamation-circle',
    'alert-circle': 'fa-exclamation-circle',
    'sync-circle-outline': 'fa-sync',
    'sync': 'fa-sync',
    'checkmark-circle-outline': 'fa-check-circle',
    'checkmark-circle': 'fa-check-circle',
    'checkmark': 'fa-check',
    'stats-chart-outline': 'fa-chart-bar',
    'stats-chart': 'fa-chart-bar',
    'copy-outline': 'fa-copy',
    'copy': 'fa-copy',
    'warning-outline': 'fa-exclamation-triangle',
    'warning': 'fa-exclamation-triangle',
    'time-outline': 'fa-clock',
    'time': 'fa-clock',
    'arrow-undo-outline': 'fa-undo',
    'arrow-undo': 'fa-undo',
    'close-circle-outline': 'fa-times-circle',
    'close-circle': 'fa-times-circle',
    'information-circle-outline': 'fa-info-circle',
    'information-circle': 'fa-info-circle',
    'download-outline': 'fa-download',
    'download': 'fa-download',
    'cart-outline': 'fa-shopping-cart',
    'cart': 'fa-shopping-cart',
    # Navigation icons
    'file-tray-full-outline': 'fa-folder-open',
    'file-tray-full': 'fa-folder-open',
    'apps-outline': 'fa-th',
    'apps': 'fa-th',
    'log-out-outline': 'fa-sign-out-alt',
    'log-out': 'fa-sign-out-alt',
    'menu-outline': 'fa-bars',
    'menu': 'fa-bars',
}

def replace_ionicons_in_file(file_path):
    """Replace ionicons with Font Awesome in a single file"""
    try:
        with open(file_path, 'r', encoding='utf-8') as f:
            content = f.read()
        
        original_content = content
        replacements_made = 0
        
        # Pattern to match ion-icon tags
        # <ion-icon name="icon-name"></ion-icon>
        # <ion-icon name="icon-name" style="..."></ion-icon>
        pattern = r'<ion-icon\s+name="([^"]+)"([^>]*)></ion-icon>'
        
        def replace_match(match):
            nonlocal replacements_made
            icon_name = match.group(1)
            attributes = match.group(2)
            
            # Get Font Awesome equivalent
            fa_icon = ICON_MAP.get(icon_name, 'fa-question-circle')
            
            # Extract style attribute if present
            style_match = re.search(r'style="([^"]*)"', attributes)
            style = f' style="{style_match.group(1)}"' if style_match else ''
            
            # Extract class attribute if present
            class_match = re.search(r'class="([^"]*)"', attributes)
            extra_class = f' {class_match.group(1)}' if class_match else ''
            
            replacements_made += 1
            return f'<i class="fas {fa_icon}{extra_class}"{style}></i>'
        
        content = re.sub(pattern, replace_match, content)
        
        if replacements_made > 0:
            with open(file_path, 'w', encoding='utf-8') as f:
                f.write(content)
            print(f"✓ {file_path}: {replacements_made} icons replaced")
            return replacements_made
        
        return 0
        
    except Exception as e:
        print(f"✗ Error processing {file_path}: {e}")
        return 0

def remove_ionicons_scripts(file_path):
    """Remove ionicons script tags"""
    try:
        with open(file_path, 'r', encoding='utf-8') as f:
            content = f.read()
        
        original_content = content
        
        # Remove ionicons script tags
        content = re.sub(
            r'<script[^>]*ionicons[^>]*></script>\s*',
            '',
            content,
            flags=re.IGNORECASE
        )
        
        if content != original_content:
            with open(file_path, 'w', encoding='utf-8') as f:
                f.write(content)
            print(f"✓ {file_path}: Ionicons scripts removed")
            return True
        
        return False
        
    except Exception as e:
        print(f"✗ Error removing scripts from {file_path}: {e}")
        return False

def main():
    print("=" * 60)
    print("IONICONS TO FONT AWESOME REPLACEMENT")
    print("=" * 60)
    print()
    
    # Directories to process
    directories = ['admin_includes', 'user_includes']
    
    # Root PHP files to process
    root_files = ['index.php', 'admin_dashboard.php', 'functions.php', 'add_entry.php', 'add_entry1.php']
    
    total_replacements = 0
    files_modified = 0
    
    # Process directories
    for directory in directories:
        if not os.path.exists(directory):
            print(f"⚠ Directory not found: {directory}")
            continue
        
        print(f"\nProcessing {directory}/...")
        print("-" * 60)
        
        for file_path in Path(directory).glob('*.php'):
            count = replace_ionicons_in_file(str(file_path))
            if count > 0:
                total_replacements += count
                files_modified += 1
            
            # Remove ionicons script tags
            remove_ionicons_scripts(str(file_path))
    
    # Process root files
    print(f"\nProcessing root files...")
    print("-" * 60)
    for file_name in root_files:
        if os.path.exists(file_name):
            count = replace_ionicons_in_file(file_name)
            if count > 0:
                total_replacements += count
                files_modified += 1
            
            # Remove ionicons script tags
            remove_ionicons_scripts(file_name)
    
    print()
    print("=" * 60)
    print("REPLACEMENT SUMMARY")
    print("=" * 60)
    print(f"Files modified: {files_modified}")
    print(f"Icons replaced: {total_replacements}")
    print()
    
    if files_modified > 0:
        print("✓ SUCCESS! Ionicons replaced with Font Awesome")
        print()
        print("Your system is now 100% offline!")
        print()
    else:
        print("⚠ No ionicons found to replace")
        print()
    
    return 0 if files_modified > 0 else 1

if __name__ == "__main__":
    try:
        exit(main())
    except Exception as e:
        print(f"\n✗ ERROR: {e}")
        exit(1)
