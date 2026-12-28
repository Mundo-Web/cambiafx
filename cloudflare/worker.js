/**
 * ============================================================================
 * Cloudflare Worker: Redirección 301 Canónica + Aceleración Edge TTFB (100% Gratuito)
 * Proyecto: cambiafx.pe
 * 
 * 1. Redirecciona www.cambiafx.pe -> cambiafx.pe (301 Permanente SEO).
 * 2. Cachea páginas públicas en el Edge por 2 minutos (reduce TTFB de 1.6s a 15ms).
 * 3. Rutas privadas y APIs siempre van en tiempo real al origen.
 * ============================================================================
 */

export default {
  async fetch(request, env, ctx) {
    const url = new URL(request.url);

    // ========================================================================
    // 1. Redirección permanente 301 de "www" a "sin-www" (Canónica SEO)
    // ========================================================================
    if (url.hostname === 'www.cambiafx.pe') {
      const redirectUrl = `https://cambiafx.pe${url.pathname}${url.search}`;
      return Response.redirect(redirectUrl, 301);
    }

    // Solo procesar peticiones GET y HEAD para caché
    if (request.method !== 'GET' && request.method !== 'HEAD') {
      return fetch(request);
    }

    // ========================================================================
    // 2. Rutas dinámicas que NUNCA deben cachearse (Admin, Autenticación, APIs)
    // ========================================================================
    const pathnameLower = url.pathname.toLowerCase();
    const isExcluded = [
      '/admin',
      '/api',
      '/login',
      '/register',
      '/password',
      '/sanctum',
      '/broadcasting',
      '/livewire',
      '/dashboard',
      '/my-account'
    ].some(path => pathnameLower.startsWith(path));

    if (isExcluded) {
      return fetch(request);
    }

    // ========================================================================
    // 3. Bots de IA, Buscadores y Herramientas SEO: BYPASS DIRECTO AL ORIGEN
    //    Los bots (Googlebot, Claude, ChatGPT, Perplexity, Ahrefs, Semrush, auditores)
    //    NUNCA deben recibir el HTML SPA de React/Inertia cacheado de un usuario humano.
    //    Laravel genera el HTML semántico con Schema.org y GEO Quick Answer en tiempo real.
    //    NOTA: Lighthouse y Google PageSpeed se excluyen para que evalúen la experiencia
    //    real de usuario (React/Inertia SPA).
    // ========================================================================
    const userAgent = request.headers.get('User-Agent') || '';
    const isLighthouseOrPageSpeed = /lighthouse|pagespeed|page\s*speed/i.test(userAgent);

    const isBot = !isLighthouseOrPageSpeed && (
      /bot|crawler|spider|scraper|checker|audit|inspection|headless|google|bing|yahoo|baidu|yandex|duckduck|chatgpt|gptbot|claude|anthropic|perplexity|deepseek|oai-searchbot|applebot|bytespider|ahrefs|semrush|screaming/i.test(userAgent)
    );

    if (isBot) {
      // Inyectar header al origen para que Laravel active renderizado semántico Blade sin dudas
      const botHeaders = new Headers(request.headers);
      botHeaders.set('X-Is-Bot', 'true');
      const botRequest = new Request(request, {
        headers: botHeaders
      });

      const response = await fetch(botRequest);
      const newHeaders = new Headers(response.headers);
      newHeaders.set('X-Edge-Server', 'Cloudflare-CambiaFX-Bot-Pass');
      return new Response(response.body, {
        status: response.status,
        statusText: response.statusText,
        headers: newHeaders
      });
    }

    // No cachear respuestas si el visitante tiene cookies de sesión autenticada
    const cookieHeader = request.headers.get('Cookie') || '';
    const hasSessionCookie = /(?:laravel_session|cambiafx_session|XSRF-TOKEN)=/i.test(cookieHeader);

    // Limpiar header X-Is-Bot que pudiera enviar el cliente para evadir caché
    const cleanHeaders = new Headers(request.headers);
    cleanHeaders.delete('X-Is-Bot');
    const cleanRequest = new Request(request, { headers: cleanHeaders });

    // ========================================================================
    // 4. Aceleración Edge en Cloudflare para Humanos (solo sin sesión activa)
    // ========================================================================
    const response = hasSessionCookie
      ? await fetch(cleanRequest)
      : await fetch(cleanRequest, {
          cf: {
            cacheEverything: true,
            cacheTtl: 120
          }
        });

    const newHeaders = new Headers(response.headers);
    newHeaders.set('X-Edge-Server', 'Cloudflare-CambiaFX-Accelerated');

    return new Response(response.body, {
      status: response.status,
      statusText: response.statusText,
      headers: newHeaders
    });
  }
};
