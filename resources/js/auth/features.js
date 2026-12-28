// Login extras the server turned on (see resources/views/app.blade.php).
function meta(name) {
    return document.querySelector(`meta[name="${name}"]`)?.getAttribute('content') || null;
}

export const RECAPTCHA_SITE_KEY = meta('recaptcha-site-key');
export const GOOGLE_SIGN_IN = meta('google-sign-in') === 'enabled';
