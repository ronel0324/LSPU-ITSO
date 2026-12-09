/**
 * COMPLETE DRAG-AND-HANG PREVENTION SYSTEM
 * 
 * Prevents system freeze when dragging ANY highlighted text ANYWHERE
 * 
 * ROOT CAUSES:
 * 1. Browser's drag-and-drop on <a> tags causes page hang
 * 2. Dragging text over ANY interactive element can trigger browser's built-in drag behavior
 * 3. Service Worker cache conflicts during drag operations
 */

(function() {
    'use strict';
    
    // Global flag to track if drag is in progress
    let isDragging = false;
    let dragTimeout = null;
    
    /**
     * Core prevention function - runs on all interactive elements
     */
    function preventDragHang() {
        // Comprehensive selector for ALL potentially problematic elements
        const selectors = [
            // Navigation & Sidebar
            '.navigation', '.navigation *',
            '.sidebar', '.sidebar *',
            'nav', 'nav *',
            '[class*="sidebar"]', '[class*="sidebar"] *',
            '[class*="navigation"]', '[class*="navigation"] *',
            '[class*="menu"]', '[class*="menu"] *',
            
            // Links
            'a', 'a *',
            
            // Buttons & Interactive
            'button', 'button *',
            '[role="button"]',
            '[onclick]',
            
            // Tables & Lists
            'table', 'table *',
            'tr', 'td', 'th',
            'ul', 'ol', 'li',
            
            // Form elements
            'select', 'input:not([type="text"]):not([type="email"]):not([type="password"]):not(textarea)',
            
            // Cards & Containers
            '[class*="card"]',
            '[class*="container"]',
            '[class*="wrapper"]'
        ];
        
        const elements = document.querySelectorAll(selectors.join(', '));
        
        elements.forEach(element => {
            // Prevent ALL drag events with maximum priority
            ['dragstart', 'drag', 'dragenter', 'dragover', 'dragleave', 'drop', 'dragend'].forEach(eventType => {
                element.addEventListener(eventType, function(e) {
                    // Stop EVERYTHING immediately
                    e.preventDefault();
                    e.stopPropagation();
                    e.stopImmediatePropagation();
                    
                    // Clear any drag state
                    if (e.dataTransfer) {
                        e.dataTransfer.effectAllowed = 'none';
                        e.dataTransfer.dropEffect = 'none';
                    }
                    
                    return false;
                }, { capture: true, passive: false });
            });
            
            // Disable draggable attribute completely
            element.setAttribute('draggable', 'false');
            
            // Prevent text selection ONLY in navigation/buttons (allow selection in content)
            if (element.matches('nav, nav *, .navigation, .navigation *, .sidebar, .sidebar *, button, button *, a, [role="button"]')) {
                element.style.userSelect = 'none';
                element.style.webkitUserSelect = 'none';
                element.style.mozUserSelect = 'none';
                element.style.msUserSelect = 'none';
            }
        });
        
        console.log(`✅ Drag prevention applied to ${elements.length} elements`);
    }
    
    /**
     * Global drag handlers - last line of defense
     */
    function setupGlobalHandlers() {
        // Monitor drag state globally
        document.addEventListener('dragstart', function(e) {
            isDragging = true;
            console.warn('⚠️ Drag detected - monitoring...');
            
            // Auto-clear drag state after 3 seconds (safety)
            if (dragTimeout) clearTimeout(dragTimeout);
            dragTimeout = setTimeout(() => {
                isDragging = false;
                console.log('✅ Drag state auto-cleared');
            }, 3000);
            
            // If dragging over problematic elements, block it
            const target = e.target;
            if (target.matches('a, button, nav, nav *, .navigation, .navigation *, .sidebar, .sidebar *')) {
                e.preventDefault();
                e.stopImmediatePropagation();
                return false;
            }
        }, { capture: true, passive: false });
        
        document.addEventListener('dragend', function() {
            isDragging = false;
            if (dragTimeout) clearTimeout(dragTimeout);
            console.log('✅ Drag ended');
        }, { capture: true, passive: false });
        
        // Global dragover prevention for entire document
        document.addEventListener('dragover', function(e) {
            // Allow drag in text inputs/textareas only
            if (e.target.matches('input[type="text"], input[type="email"], input[type="password"], textarea, [contenteditable="true"]')) {
                return; // Allow normal drag here
            }
            
            // Block everywhere else
            e.preventDefault();
            e.stopPropagation();
            if (e.dataTransfer) {
                e.dataTransfer.dropEffect = 'none';
            }
            return false;
        }, { capture: true, passive: false });
        
        // Global drop prevention
        document.addEventListener('drop', function(e) {
            // Allow drop in text inputs/textareas only
            if (e.target.matches('input[type="text"], input[type="email"], input[type="password"], textarea, [contenteditable="true"]')) {
                return;
            }
            
            // Block everywhere else
            e.preventDefault();
            e.stopPropagation();
            return false;
        }, { capture: true, passive: false });
        
        console.log('✅ Global drag handlers installed');
    }
    
    /**
     * Emergency recovery - detect and fix hanging state
     */
    function setupEmergencyRecovery() {
        let mousedownTime = 0;
        
        document.addEventListener('mousedown', function() {
            mousedownTime = Date.now();
        });
        
        document.addEventListener('mouseup', function() {
            // If drag was active for too long, force reset
            if (isDragging && (Date.now() - mousedownTime) > 2000) {
                console.warn('⚠️ Potential hang detected - forcing recovery');
                isDragging = false;
                if (dragTimeout) clearTimeout(dragTimeout);
                
                // Force clear any selection
                if (window.getSelection) {
                    window.getSelection().removeAllRanges();
                }
            }
        });
        
        // Monitor for stuck drag state
        setInterval(function() {
            if (isDragging) {
                console.warn('⚠️ Drag state still active - checking...');
            }
        }, 5000);
        
        console.log('✅ Emergency recovery system active');
    }
    
    /**
     * Initialize all protection systems
     */
    function initializeFullProtection() {
        preventDragHang();
        setupGlobalHandlers();
        setupEmergencyRecovery();
        console.log('🛡️ COMPLETE DRAG PROTECTION SYSTEM ACTIVE');
    }
    
    // Apply protection as early as possible
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initializeFullProtection);
    } else {
        initializeFullProtection();
    }
    
    // Re-apply when DOM changes (for dynamically loaded content)
    const observer = new MutationObserver(function(mutations) {
        let shouldReapply = false;
        mutations.forEach(function(mutation) {
            if (mutation.addedNodes.length > 0) {
                shouldReapply = true;
            }
        });
        if (shouldReapply) {
            preventDragHang();
        }
    });
    
    // Start observing when DOM is ready
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function() {
            observer.observe(document.body, {
                childList: true,
                subtree: true
            });
        });
    } else {
        observer.observe(document.body, {
            childList: true,
            subtree: true
        });
    }
    
    // Re-apply when page becomes visible again
    document.addEventListener('visibilitychange', function() {
        if (!document.hidden) {
            initializeFullProtection();
        }
    });
    
    // Expose emergency recovery function globally
    window.fixDragHang = function() {
        console.log('🔧 Manual recovery triggered');
        isDragging = false;
        if (dragTimeout) clearTimeout(dragTimeout);
        if (window.getSelection) {
            window.getSelection().removeAllRanges();
        }
        initializeFullProtection();
    };
})();
