import { useEffect, useRef } from 'react';
import { RECAPTCHA_SITE_KEY } from '../auth/features';

let scriptPromise = null;

// Load Google's reCAPTCHA script once, in explicit-render mode.
function loadScript() {
    if (window.grecaptcha?.render) return Promise.resolve(window.grecaptcha);
    if (!scriptPromise) {
        scriptPromise = new Promise((resolve, reject) => {
            window.__opporaRecaptchaReady = () => resolve(window.grecaptcha);
            const script = document.createElement('script');
            script.src = 'https://www.google.com/recaptcha/api.js?onload=__opporaRecaptchaReady&render=explicit';
            script.async = true;
            script.defer = true;
            script.onerror = () => {
                scriptPromise = null;
                reject(new Error('reCAPTCHA failed to load'));
            };
            document.head.appendChild(script);
        });
    }
    return scriptPromise;
}

/*
 * "I'm not a robot" checkbox. Google puts the token in a hidden
 * g-recaptcha-response field inside the form, so the form sends it as is.
 * Give it a new `key` after each submit: a token can be checked only once.
 */
export default function Recaptcha({ error }) {
    const box = useRef(null);

    useEffect(() => {
        if (!RECAPTCHA_SITE_KEY) return undefined;
        let cancelled = false;
        loadScript()
            .then((grecaptcha) => {
                if (cancelled || !box.current || box.current.childElementCount) return;
                grecaptcha.render(box.current, { sitekey: RECAPTCHA_SITE_KEY });
            })
            .catch(() => {});
        return () => {
            cancelled = true;
        };
    }, []);

    if (!RECAPTCHA_SITE_KEY) return null;

    return (
        <div>
            <div ref={box} className="min-h-[78px]" />
            {error && <p className="mt-1.5 text-[13px] text-red-700">{error}</p>}
        </div>
    );
}
