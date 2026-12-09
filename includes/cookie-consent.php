<!-- Cookie Consent Banner -->
<div id="cookieConsentBanner" class="cookie-consent-banner" role="dialog" aria-labelledby="cookieConsentTitle" aria-describedby="cookieConsentDesc" style="display: none;">
    <div class="cookie-consent-content">
        <div class="cookie-consent-text">
            <h3 id="cookieConsentTitle">We Use Cookies</h3>
            <p id="cookieConsentDesc">
                This website uses essential cookies to ensure proper functionality and security. 
                By continuing to use this site, you consent to our use of cookies. 
                <a href="cookie-policy.php" target="_blank" rel="noopener noreferrer">Learn more</a>
            </p>
        </div>
        <div class="cookie-consent-actions">
            <button id="acceptCookies" class="btn-accept" aria-label="Accept cookies">
                <i class="fas fa-check"></i> Accept
            </button>
            <button id="declineCookies" class="btn-decline" aria-label="Decline non-essential cookies">
                Decline
            </button>
        </div>
    </div>
</div>

<style>
.cookie-consent-banner {
    position: fixed;
    bottom: 0;
    left: 0;
    right: 0;
    background: linear-gradient(135deg, #28453D 0%, #3D6157 100%);
    color: white;
    padding: 20px;
    box-shadow: 0 -4px 20px rgba(0,0,0,0.3);
    z-index: 999999;
    animation: slideUp 0.5s ease-out;
}

@keyframes slideUp {
    from {
        transform: translateY(100%);
        opacity: 0;
    }
    to {
        transform: translateY(0);
        opacity: 1;
    }
}

.cookie-consent-content {
    max-width: 1200px;
    margin: 0 auto;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 30px;
}

.cookie-consent-text h3 {
    margin: 0 0 8px 0;
    font-size: 1.2rem;
    font-weight: 600;
    color: white;
}

.cookie-consent-text p {
    margin: 0;
    font-size: 0.95rem;
    line-height: 1.5;
    color: rgba(255, 255, 255, 0.95);
}

.cookie-consent-text a {
    color: #7BA094;
    text-decoration: underline;
    font-weight: 600;
}

.cookie-consent-text a:hover {
    color: #9BC4B8;
}

.cookie-consent-actions {
    display: flex;
    gap: 15px;
    flex-shrink: 0;
}

.cookie-consent-actions button {
    padding: 12px 28px;
    font-size: 1rem;
    font-weight: 600;
    border: none;
    border-radius: 6px;
    cursor: pointer;
    transition: all 0.3s ease;
    white-space: nowrap;
}

.btn-accept {
    background: #7BA094;
    color: white;
}

.btn-accept:hover {
    background: #9BC4B8;
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(0,0,0,0.2);
}

.btn-accept:focus {
    outline: 3px solid rgba(123, 160, 148, 0.5);
    outline-offset: 2px;
}

.btn-decline {
    background: rgba(255, 255, 255, 0.15);
    color: white;
    border: 2px solid rgba(255, 255, 255, 0.3);
}

.btn-decline:hover {
    background: rgba(255, 255, 255, 0.25);
}

.btn-decline:focus {
    outline: 3px solid rgba(255, 255, 255, 0.5);
    outline-offset: 2px;
}

/* Responsive Design */
@media (max-width: 768px) {
    .cookie-consent-content {
        flex-direction: column;
        align-items: stretch;
        gap: 20px;
    }
    
    .cookie-consent-actions {
        flex-direction: column;
        width: 100%;
    }
    
    .cookie-consent-actions button {
        width: 100%;
    }
}

/* Accessibility: High Contrast Mode */
@media (prefers-contrast: high) {
    .cookie-consent-banner {
        background: #000;
        border-top: 3px solid #fff;
    }
    
    .btn-accept {
        background: #fff;
        color: #000;
    }
    
    .btn-decline {
        border-color: #fff;
    }
}

/* Reduced Motion */
@media (prefers-reduced-motion: reduce) {
    .cookie-consent-banner {
        animation: none;
    }
    
    .btn-accept:hover,
    .btn-decline:hover {
        transform: none;
    }
}
</style>

<script>
(function() {
    'use strict';
    
    // Helper: Set a cookie
    function setCookie(name, value, days) {
        const date = new Date();
        date.setTime(date.getTime() + (days * 24 * 60 * 60 * 1000));
        document.cookie = `${name}=${value};expires=${date.toUTCString()};path=/;SameSite=Lax`;
    }
    
    // Helper: Get a cookie
    function getCookie(name) {
        const value = `; ${document.cookie}`;
        const parts = value.split(`; ${name}=`);
        if (parts.length === 2) return parts.pop().split(';').shift();
        return null;
    }
    
    // Check if user has already consented
    function hasConsented() {
        return getCookie('cookie_consent') !== null;
    }
    
    // Show banner if no consent recorded
    function showBanner() {
        const banner = document.getElementById('cookieConsentBanner');
        if (banner && !hasConsented()) {
            banner.style.display = 'block';
            
            // Set focus to accept button for accessibility
            setTimeout(() => {
                document.getElementById('acceptCookies').focus();
            }, 600);
        }
    }
    
    // Hide banner
    function hideBanner() {
        const banner = document.getElementById('cookieConsentBanner');
        if (banner) {
            banner.style.animation = 'slideDown 0.5s ease-out';
            setTimeout(() => {
                banner.style.display = 'none';
            }, 500);
        }
    }
    
    // Accept cookies
    function acceptCookies() {
        setCookie('cookie_consent', 'accepted', 365);
        setCookie('cookie_consent_date', new Date().toISOString(), 365);
        hideBanner();
        
        // Optional: Send analytics event (if implemented)
        // trackEvent('cookie_consent', 'accepted');
    }
    
    // Decline cookies (note: essential cookies still used)
    function declineCookies() {
        setCookie('cookie_consent', 'declined', 365);
        setCookie('cookie_consent_date', new Date().toISOString(), 365);
        hideBanner();
        
        // Show info message
        alert('Essential cookies are still required for system functionality. You can manage cookie preferences in your browser settings.');
        
        // Optional: Send analytics event
        // trackEvent('cookie_consent', 'declined');
    }
    
    function handleKeyboard(e) {
        if (e.key !== 'Escape') return;

        // Walang gagawin kung may consent na o hindi nakikita ang banner
        const banner = document.getElementById('cookieConsentBanner');
        if (hasConsented() || !banner || banner.style.display !== 'block') return;

        declineCookies();
    }
    
    // Initialize on DOM ready
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
    
    function init() {
        showBanner();
        
        // Event listeners
        const acceptBtn = document.getElementById('acceptCookies');
        const declineBtn = document.getElementById('declineCookies');
        
        if (acceptBtn) {
            acceptBtn.addEventListener('click', acceptCookies);
        }
        
        if (declineBtn) {
            declineBtn.addEventListener('click', declineCookies);
        }
        
        // Keyboard support
        document.addEventListener('keydown', handleKeyboard);
    }
})();
</script>

<style>
@keyframes slideDown {
    from {
        transform: translateY(0);
        opacity: 1;
    }
    to {
        transform: translateY(100%);
        opacity: 0;
    }
}
</style>
