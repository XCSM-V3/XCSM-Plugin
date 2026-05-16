/**
 * sw.js — Service Worker XCSM
 *
 * Implemente la strategie de cache Offline-First pour le lecteur XCSM.
 *
 * Strategies par type de ressource :
 *
 *  1. Pages lecteur (/xcsm/reader/*)
 *     Strategie : Cache-First avec Network Fallback.
 *     La page est servie depuis le cache si disponible.
 *     Si non cachee, reseau puis mise en cache pour la prochaine fois.
 *
 *  2. Granules JSON (/xcsm/reader/*/granule/*)
 *     Strategie : Cache-First.
 *     Le contenu d'un granule ne change pas une fois synchronise.
 *     Mise en cache indefiniment (invalidee lors d'une re-sync).
 *
 *  3. Assets statiques (CSS, JS, fonts)
 *     Strategie : Cache-First (version figee par build hash).
 *
 *  4. Routes admin et webhook
 *     Pas de cache — toujours reseau.
 *
 * Installation :
 *  Copier ce fichier dans public/sw.js de Moodle-Client.
 *  Enregistrer depuis app.js :
 *
 *    if ('serviceWorker' in navigator) {
 *        navigator.serviceWorker.register('/sw.js');
 *    }
 *
 * Invalidation du cache :
 *  Incrementer CACHE_VERSION lors d'une mise a jour du plugin.
 *  L'ancien cache sera supprime dans l'evenement 'activate'.
 */

'use strict';

// Version du cache — incrementer pour invalider le cache existant
const CACHE_VERSION  = 'xcsm-v1.0.0';

// Noms des caches par categorie
const CACHE_PAGES    = `${CACHE_VERSION}-pages`;
const CACHE_GRANULES = `${CACHE_VERSION}-granules`;
const CACHE_ASSETS   = `${CACHE_VERSION}-assets`;

// Extensions d'assets a mettre en cache
const CACHEABLE_ASSETS = ['.css', '.js', '.woff2', '.woff', '.ttf', '.png', '.svg', '.ico'];

// Duree maximale du cache des pages lecteur (24 heures en ms)
const PAGE_CACHE_TTL_MS = 24 * 60 * 60 * 1000;

// ============================================================================
// INSTALL — mise en cache des ressources statiques critiques
// ============================================================================
self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(CACHE_ASSETS).then((cache) => {
            // Precache minimal — uniquement les ressources offline critiques
            // Les URLs exactes dependent de votre build (Vite/Mix hash).
            return cache.addAll([
                '/xcsm/reader-offline-fallback',
            ]).catch(() => {
                // Echec non bloquant — le precache est optionnel
            });
        }).then(() => self.skipWaiting())
    );
});

// ============================================================================
// ACTIVATE — suppression des anciens caches
// ============================================================================
self.addEventListener('activate', (event) => {
    const currentCaches = [CACHE_PAGES, CACHE_GRANULES, CACHE_ASSETS];

    event.waitUntil(
        caches.keys().then((cacheNames) => {
            return Promise.all(
                cacheNames
                    .filter(name => ! currentCaches.includes(name))
                    .map(name => {
                        console.log('[SW] Suppression ancien cache :', name);
                        return caches.delete(name);
                    })
            );
        }).then(() => self.clients.claim())
    );
});

// ============================================================================
// FETCH — interception des requetes
// ============================================================================
self.addEventListener('fetch', (event) => {
    const url = new URL(event.request.url);

    // Ne pas intercepter les requetes non-GET
    if (event.request.method !== 'GET') return;

    // Ne pas intercepter les routes non-XCSM
    if (! url.pathname.startsWith('/xcsm/')) return;

    // Ne pas intercepter : admin, webhook, API interne (progression, recherche)
    if (
        url.pathname.startsWith('/xcsm/admin') ||
        url.pathname.startsWith('/xcsm/webhook') ||
        url.pathname.startsWith('/xcsm/api/progression') ||
        url.pathname.startsWith('/xcsm-studio')
    ) {
        return; // Laisser passer — pas de cache
    }

    // -----------------------------------------------------------------------
    // Granules (contenu figé apres sync) — Cache-First strict
    // -----------------------------------------------------------------------
    if (url.pathname.match(/\/xcsm\/reader\/cours\/[^/]+\/granule\//)) {
        event.respondWith(cacheFirstStrict(event.request, CACHE_GRANULES));
        return;
    }

    // -----------------------------------------------------------------------
    // Pages lecteur — Cache-First avec TTL
    // -----------------------------------------------------------------------
    if (url.pathname.startsWith('/xcsm/reader/')) {
        event.respondWith(cacheFirstWithTTL(event.request, CACHE_PAGES, PAGE_CACHE_TTL_MS));
        return;
    }

    // -----------------------------------------------------------------------
    // Assets statiques (CSS/JS/fonts) — Cache-First
    // -----------------------------------------------------------------------
    const ext = url.pathname.substring(url.pathname.lastIndexOf('.'));
    if (CACHEABLE_ASSETS.includes(ext)) {
        event.respondWith(cacheFirstStrict(event.request, CACHE_ASSETS));
        return;
    }

    // -----------------------------------------------------------------------
    // Recherche FULLTEXT — Network-First (les resultats peuvent changer)
    // -----------------------------------------------------------------------
    if (url.pathname.startsWith('/xcsm/api/recherche') || url.pathname.startsWith('/xcsm/recherche')) {
        event.respondWith(networkFirst(event.request, CACHE_PAGES));
        return;
    }
});

// ============================================================================
// Strategies de cache
// ============================================================================

/**
 * Cache-First strict : retourne le cache sans le valider si present.
 * Sinon tente le reseau et met en cache la reponse.
 *
 * @param {Request} request
 * @param {string}  cacheName
 * @returns {Promise<Response>}
 */
async function cacheFirstStrict(request, cacheName) {
    const cached = await caches.match(request, { cacheName });
    if (cached) return cached;

    try {
        const response = await fetch(request);
        if (response.ok) {
            const cache = await caches.open(cacheName);
            cache.put(request, response.clone());
        }
        return response;
    } catch (err) {
        return offlineFallback();
    }
}

/**
 * Cache-First avec TTL : comme cacheFirstStrict mais invalide le cache
 * si la reponse cachee est plus vieille que ttlMs.
 *
 * Les metadonnees de timestamp sont stockees dans un header custom
 * ajoute au moment de la mise en cache.
 *
 * @param {Request} request
 * @param {string}  cacheName
 * @param {number}  ttlMs
 * @returns {Promise<Response>}
 */
async function cacheFirstWithTTL(request, cacheName, ttlMs) {
    const cached = await caches.match(request, { cacheName });
    if (cached) {
        const cachedAt = parseInt(cached.headers.get('X-SW-Cached-At') || '0');
        if (Date.now() - cachedAt < ttlMs) {
            return cached;
        }
        // Cache expire — on le supprime et on re-fetch
    }

    try {
        const response = await fetch(request);
        if (response.ok) {
            // Ajout du timestamp dans les headers de la reponse mise en cache
            const headers    = new Headers(response.headers);
            headers.set('X-SW-Cached-At', Date.now().toString());
            const cachedResp = new Response(await response.clone().blob(), {
                status     : response.status,
                statusText : response.statusText,
                headers,
            });
            const cache = await caches.open(cacheName);
            cache.put(request, cachedResp);
            return response;
        }
        return cached || response;
    } catch (err) {
        if (cached) return cached;
        return offlineFallback();
    }
}

/**
 * Network-First : tente le reseau d'abord.
 * Si offline, retourne le cache si disponible.
 *
 * @param {Request} request
 * @param {string}  cacheName
 * @returns {Promise<Response>}
 */
async function networkFirst(request, cacheName) {
    try {
        const response = await fetch(request);
        if (response.ok) {
            const cache = await caches.open(cacheName);
            cache.put(request, response.clone());
        }
        return response;
    } catch (err) {
        const cached = await caches.match(request, { cacheName });
        return cached || offlineFallback();
    }
}

/**
 * Retourne une reponse de fallback quand le contenu n'est pas disponible
 * et que le reseau est injoignable.
 *
 * Retourne un JSON minimal pour les requetes /xcsm/api/*,
 * et un HTML generique pour les pages.
 *
 * @returns {Response}
 */
function offlineFallback() {
    const body = JSON.stringify({
        offline : true,
        message : 'Contenu non disponible hors ligne. Reconnectez-vous pour charger ce contenu.',
    });
    return new Response(body, {
        status  : 503,
        headers : { 'Content-Type': 'application/json; charset=utf-8' },
    });
}

// ============================================================================
// MESSAGE — invalidation manuelle du cache apres une re-sync
// ============================================================================

/**
 * Ecoute les messages de la page pour invalider le cache d'un cours specifique.
 *
 * Envoyer depuis le composant Alpine.js apres une sync reussie :
 *   navigator.serviceWorker.controller?.postMessage({
 *       type: 'XCSM_INVALIDATE_COURS',
 *       coursId: 'uuid-du-cours'
 *   });
 */
self.addEventListener('message', async (event) => {
    if (event.data?.type === 'XCSM_INVALIDATE_COURS') {
        const coursId = event.data.coursId;
        if (! coursId) return;

        // Supprime toutes les entrees du cache contenant l'UUID de ce cours
        for (const cacheName of [CACHE_PAGES, CACHE_GRANULES]) {
            const cache = await caches.open(cacheName);
            const keys  = await cache.keys();
            for (const request of keys) {
                if (request.url.includes(coursId)) {
                    await cache.delete(request);
                    console.log('[SW] Cache invalide :', request.url);
                }
            }
        }
    }
});
