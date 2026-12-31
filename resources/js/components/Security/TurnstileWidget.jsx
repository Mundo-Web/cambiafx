import React, { useEffect, useRef } from "react";

const TURNSTILE_SCRIPT_ID = "cf-turnstile-script";

function loadTurnstileScript() {
    if (typeof window === "undefined") return Promise.resolve(false);
    if (window.turnstile) return Promise.resolve(true);

    return new Promise((resolve) => {
        const existing = document.getElementById(TURNSTILE_SCRIPT_ID);
        if (existing) {
            existing.addEventListener("load", () => resolve(!!window.turnstile), { once: true });
            existing.addEventListener("error", () => resolve(false), { once: true });
            return;
        }

        const script = document.createElement("script");
        script.id = TURNSTILE_SCRIPT_ID;
        script.src = "https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit";
        script.async = true;
        script.defer = true;
        script.onload = () => resolve(!!window.turnstile);
        script.onerror = () => resolve(false);
        document.head.appendChild(script);
    });
}

export function getTurnstileSiteKey() {
    if (typeof window !== "undefined" && window.__TURNSTILE_SITE_KEY__) {
        return window.__TURNSTILE_SITE_KEY__;
    }
    return import.meta.env?.VITE_TURNSTILE_SITE_KEY || "";
}

/**
 * Widget reutilizable de Cloudflare Turnstile + campo honeypot oculto.
 * Si TURNSTILE_SITE_KEY no está configurado aún en .env, solo renderiza el honeypot.
 */
export default function TurnstileWidget({
    action = "contact",
    theme = "auto",
    size = "normal",
    onVerify,
    resetKey = 0,
    className = "",
}) {
    const containerRef = useRef(null);
    const widgetIdRef = useRef(null);
    const siteKey = getTurnstileSiteKey();

    useEffect(() => {
        if (!siteKey) return;
        let cancelled = false;

        loadTurnstileScript().then((loaded) => {
            if (cancelled || !loaded || !containerRef.current || !window.turnstile) {
                return;
            }
            if (widgetIdRef.current !== null) {
                try {
                    window.turnstile.remove(widgetIdRef.current);
                } catch (_) {}
                widgetIdRef.current = null;
            }

            widgetIdRef.current = window.turnstile.render(containerRef.current, {
                sitekey: siteKey,
                action,
                theme,
                size,
                callback: (token) => onVerify?.(token),
                "expired-callback": () => onVerify?.(""),
                "error-callback": () => onVerify?.(""),
            });
        });

        return () => {
            cancelled = true;
            if (widgetIdRef.current !== null && window.turnstile) {
                try {
                    window.turnstile.remove(widgetIdRef.current);
                } catch (_) {}
                widgetIdRef.current = null;
            }
        };
    }, [siteKey, action, theme, size]);

    useEffect(() => {
        if (resetKey > 0 && widgetIdRef.current !== null && window.turnstile) {
            try {
                window.turnstile.reset(widgetIdRef.current);
            } catch (_) {}
            onVerify?.("");
        }
    }, [resetKey]);

    return (
        <>
            {/* Honeypot invisible para bots */}
            <div style={{ position: "absolute", left: "-9999px", opacity: 0, pointerEvents: "none" }} aria-hidden="true">
                <label htmlFor={`website_${action}`}>No llenar este campo</label>
                <input
                    id={`website_${action}`}
                    type="text"
                    name="website"
                    tabIndex={-1}
                    autoComplete="off"
                />
            </div>
            {siteKey && <div ref={containerRef} className={className} />}
        </>
    );
}
