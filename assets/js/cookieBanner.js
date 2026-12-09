/**
 * Cookie Consent Banner
 * GDPR/DSGVO compliant cookie consent management
 *
 * Categories:
 * - necessary: Always enabled (required for website function)
 * - analytics: Google Analytics 4
 * - marketing: Marketing cookies
 */

class CookieBanner {
    constructor() {
        this.consentKey = 'cookie_consent';
        this.consentIdKey = 'consent_id';
        this.preferences = this.loadPreferences();
        this.init();
    }

    init() {
        // Check if consent has been given
        if (!this.hasConsent()) {
            this.showBanner();
        } else {
            // Apply saved preferences
            this.applyPreferences();
        }

        // Listen for manual settings opening
        this.setupEventListeners();
    }

    hasConsent() {
        return localStorage.getItem(this.consentKey) !== null;
    }

    loadPreferences() {
        const saved = localStorage.getItem(this.consentKey);
        if (saved) {
            try {
                return JSON.parse(saved);
            } catch (e) {
                console.error('Failed to parse cookie preferences:', e);
            }
        }
        // Default preferences
        return {
            necessary: true,  // Always true
            analytics: false,
            marketing: false
        };
    }

    savePreferences(preferences) {
        this.preferences = { ...this.preferences, ...preferences };
        localStorage.setItem(this.consentKey, JSON.stringify(this.preferences));

        // Generate or get consent ID
        let consentId = localStorage.getItem(this.consentIdKey);
        if (!consentId) {
            consentId = this.generateConsentId();
            localStorage.setItem(this.consentIdKey, consentId);
        }

        // Send to backend
        this.logConsent(consentId, this.preferences);
    }

    generateConsentId() {
        return 'consent_' + Date.now() + '_' + Math.random().toString(36).substr(2, 9);
    }

    async logConsent(consentId, preferences) {
        try {
            const response = await fetch('/api/cookie-consent', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({
                    consent_id: consentId,
                    ...preferences
                })
            });

            if (!response.ok) {
                console.error('Failed to log consent:', await response.text());
            }
        } catch (error) {
            console.error('Error logging consent:', error);
        }
    }

    applyPreferences() {
        // Load Google Analytics if analytics consent is given
        if (this.preferences.analytics) {
            this.loadGoogleAnalytics();
        }

        // Load marketing scripts if marketing consent is given
        if (this.preferences.marketing) {
            this.loadMarketingScripts();
        }
    }

    loadGoogleAnalytics() {
        // Check if already loaded
        if (window.dataLayer) return;

        // Google Analytics 4
        const GA_MEASUREMENT_ID = 'G-20VBJWNJ3L'; // TODO: Replace with actual GA4 measurement ID

        // Load gtag.js
        const script = document.createElement('script');
        script.async = true;
        script.src = `https://www.googletagmanager.com/gtag/js?id=${GA_MEASUREMENT_ID}`;
        document.head.appendChild(script);

        // Initialize dataLayer
        window.dataLayer = window.dataLayer || [];
        function gtag(){dataLayer.push(arguments);}
        gtag('js', new Date());
        gtag('config', GA_MEASUREMENT_ID, {
            'anonymize_ip': true,
            'cookie_flags': 'SameSite=None;Secure'
        });

        console.log('Google Analytics loaded');
    }

    loadMarketingScripts() {
        // Placeholder for marketing scripts
        console.log('Marketing scripts enabled');
    }

    showBanner() {
        const banner = this.createBanner();
        document.body.appendChild(banner);

        // Animate in
        setTimeout(() => {
            banner.classList.add('show');
        }, 100);
    }

    hideBanner() {
        const banner = document.getElementById('cookie-banner');
        if (banner) {
            banner.classList.remove('show');
            // Ausblenden dauert 200 ms (cookieBanner.css)
            setTimeout(() => {
                banner.remove();
            }, 220);
        }
    }

    createBanner() {
        const banner = document.createElement('div');
        banner.id = 'cookie-banner';
        banner.className = 'cookie-banner';
        banner.innerHTML = `
            <div class="cookie-banner-content">
                <div class="cookie-banner-icon">
                    <svg width="24" height="24" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                    </svg>
                </div>
                <div class="cookie-banner-text">
                    <h3>Wir verwenden Cookies</h3>
                    <p>Wir verwenden Cookies und ähnliche Technologien, um Ihr Erlebnis zu verbessern und unsere Website zu analysieren. Sie können Ihre Präferenzen anpassen oder alle Cookies akzeptieren.</p>
                </div>
                <div class="cookie-banner-actions">
                    <button class="btn-cookie-settings" onclick="cookieBanner.showSettings()">
                        <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"></path>
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
                        </svg>
                        Einstellungen
                    </button>
                    <button class="btn-cookie-accept" onclick="cookieBanner.acceptAll()">
                        <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
                        </svg>
                        Alle akzeptieren
                    </button>
                </div>
            </div>
        `;
        return banner;
    }

    acceptAll() {
        this.savePreferences({
            necessary: true,
            analytics: true,
            marketing: true
        });
        this.applyPreferences();
        this.hideBanner();
    }

    showSettings() {
        const modal = this.createSettingsModal();
        document.body.appendChild(modal);

        // Animate in
        setTimeout(() => {
            modal.classList.add('show');
        }, 10);
    }

    hideSettings() {
        const modal = document.getElementById('cookie-settings-modal');
        if (modal) {
            modal.classList.remove('show');
            setTimeout(() => {
                modal.remove();
            }, 170);
        }
    }

    createSettingsModal() {
        const modal = document.createElement('div');
        modal.id = 'cookie-settings-modal';
        modal.className = 'cookie-settings-modal';
        modal.innerHTML = `
            <div class="cookie-settings-overlay" onclick="cookieBanner.hideSettings()"></div>
            <div class="cookie-settings-content">
                <div class="cookie-settings-header">
                    <h2>Cookie-Einstellungen</h2>
                    <button class="cookie-settings-close" onclick="cookieBanner.hideSettings()">
                        <svg width="24" height="24" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                        </svg>
                    </button>
                </div>

                <div class="cookie-settings-body">
                    <p class="cookie-settings-intro">
                        Wir verwenden Cookies, um Ihre Erfahrung auf unserer Website zu verbessern. Sie können Ihre Präferenzen für verschiedene Cookie-Kategorien unten anpassen.
                    </p>

                    <!-- Necessary Cookies -->
                    <div class="cookie-category">
                        <div class="cookie-category-header">
                            <div class="cookie-category-info">
                                <h3>
                                    <svg width="20" height="20" fill="currentColor" viewBox="0 0 20 20">
                                        <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"></path>
                                    </svg>
                                    Notwendige Cookies
                                    <span class="cookie-category-badge">Immer aktiv</span>
                                </h3>
                                <p>Diese Cookies sind für die grundlegende Funktionalität der Website erforderlich und können nicht deaktiviert werden.</p>
                            </div>
                            <div class="cookie-toggle">
                                <input type="checkbox" id="cookie-necessary" checked disabled>
                                <label for="cookie-necessary" class="toggle-disabled"></label>
                            </div>
                        </div>
                    </div>

                    <!-- Analytics Cookies -->
                    <div class="cookie-category">
                        <div class="cookie-category-header">
                            <div class="cookie-category-info">
                                <h3>
                                    <svg width="20" height="20" fill="currentColor" viewBox="0 0 20 20">
                                        <path d="M2 11a1 1 0 011-1h2a1 1 0 011 1v5a1 1 0 01-1 1H3a1 1 0 01-1-1v-5zM8 7a1 1 0 011-1h2a1 1 0 011 1v9a1 1 0 01-1 1H9a1 1 0 01-1-1V7zM14 4a1 1 0 011-1h2a1 1 0 011 1v12a1 1 0 01-1 1h-2a1 1 0 01-1-1V4z"></path>
                                    </svg>
                                    Analyse-Cookies
                                </h3>
                                <p>Diese Cookies helfen uns zu verstehen, wie Besucher mit unserer Website interagieren. Wir verwenden Google Analytics 4 zur Reichweitenmessung.</p>
                            </div>
                            <div class="cookie-toggle">
                                <input type="checkbox" id="cookie-analytics" ${this.preferences.analytics ? 'checked' : ''}>
                                <label for="cookie-analytics"></label>
                            </div>
                        </div>
                    </div>

                    <!-- Marketing Cookies -->
                    <div class="cookie-category">
                        <div class="cookie-category-header">
                            <div class="cookie-category-info">
                                <h3>
                                    <svg width="20" height="20" fill="currentColor" viewBox="0 0 20 20">
                                        <path fill-rule="evenodd" d="M18 13V5a2 2 0 00-2-2H4a2 2 0 00-2 2v8a2 2 0 002 2h3l3 3 3-3h3a2 2 0 002-2zM5 7a1 1 0 011-1h8a1 1 0 110 2H6a1 1 0 01-1-1zm1 3a1 1 0 100 2h3a1 1 0 100-2H6z" clip-rule="evenodd"></path>
                                    </svg>
                                    Marketing-Cookies
                                </h3>
                                <p>Diese Cookies werden verwendet, um Ihnen relevante Werbung und Marketinginhalte anzuzeigen.</p>
                            </div>
                            <div class="cookie-toggle">
                                <input type="checkbox" id="cookie-marketing" ${this.preferences.marketing ? 'checked' : ''}>
                                <label for="cookie-marketing"></label>
                            </div>
                        </div>
                    </div>

                    <div class="cookie-settings-links">
                        <a href="/datenschutz" target="_blank">Datenschutzerklärung</a>
                        <a href="/impressum" target="_blank">Impressum</a>
                    </div>
                </div>

                <div class="cookie-settings-footer">
                    <button class="btn-cookie-reject" onclick="cookieBanner.saveSettings(false, false)">
                        Nur notwendige
                    </button>
                    <button class="btn-cookie-save" onclick="cookieBanner.saveCurrentSettings()">
                        Auswahl speichern
                    </button>
                    <button class="btn-cookie-accept-all" onclick="cookieBanner.acceptAll(); cookieBanner.hideSettings()">
                        Alle akzeptieren
                    </button>
                </div>
            </div>
        `;
        return modal;
    }

    saveSettings(analytics, marketing) {
        this.savePreferences({
            necessary: true,
            analytics: analytics,
            marketing: marketing
        });
        this.applyPreferences();
        this.hideSettings();
        this.hideBanner();

        // Reload page if settings changed significantly
        if (analytics && !this.preferences.analytics) {
            window.location.reload();
        }
    }

    saveCurrentSettings() {
        const analytics = document.getElementById('cookie-analytics').checked;
        const marketing = document.getElementById('cookie-marketing').checked;
        this.saveSettings(analytics, marketing);
    }

    setupEventListeners() {
        // Listen for custom event to reopen settings
        document.addEventListener('openCookieSettings', () => {
            this.showSettings();
        });
    }

    // Public method to reopen settings
    static openSettings() {
        document.dispatchEvent(new Event('openCookieSettings'));
    }
}

// Initialize when DOM is ready
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => {
        window.cookieBanner = new CookieBanner();
    });
} else {
    window.cookieBanner = new CookieBanner();
}