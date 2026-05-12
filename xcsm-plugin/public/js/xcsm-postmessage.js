/**
 * xcsm-postmessage.js
 * =============================================================================
 * Bridge postMessage — Communication entre Moodle-Client et l iFrame XCSM
 * =============================================================================
 *
 * Ce script est charge dans la page PARENTE (Moodle-Client), pas dans l iFrame.
 * Il centralise la reception des messages postMessage de l iFrame XCSM Next.js
 * et les redistribue sous forme d evenements DOM natifs.
 *
 * Architecture :
 *   iFrame XCSM (Next.js) → postMessage → [ce script] → CustomEvent DOM
 *   ↳ Alpine.js ecoute les CustomEvents sur le container de l iFrame
 *
 * Utilisation dans un script de page Moodle-Client :
 *   import { initXcsmBridge } from '/vendor/xcsm/js/xcsm-postmessage.js';
 *   initXcsmBridge({
 *       xcsmOrigin:  'https://xcsm-frontend.example.com',
 *       targetFrame: document.getElementById('xcsm-studio-iframe'),
 *   });
 *
 * Ou via la balise script classique :
 *   <script src="{{ asset('vendor/xcsm/js/xcsm-postmessage.js') }}"></script>
 *
 * Publication : php artisan vendor:publish --tag=xcsm-assets
 */

'use strict';

(function (window) {

    /**
     * XCSM_EVENTS
     *
     * Liste des types d evenements postMessage reconnus depuis l iFrame XCSM.
     * Correspond aux types emis par le frontend Next.js XCSM.
     */
    const XCSM_EVENTS = Object.freeze({
        READY:            'XCSM_READY',
        COURS_TITRE:      'XCSM_COURS_TITRE',
        PUBLISH_SUCCESS:  'XCSM_PUBLISH_SUCCESS',
        COURSE_UPDATED:   'XCSM_COURSE_UPDATED',
        GRANULE_CHANGED:  'XCSM_GRANULE_CHANGED',
        QCM_COMPLETED:    'XCSM_QCM_COMPLETED',
        HEIGHT_CHANGED:   'XCSM_HEIGHT_CHANGED',
        ERROR:            'XCSM_ERROR',
    });

    /**
     * XcsmBridge
     *
     * Classe principale du bridge postMessage.
     */
    class XcsmBridge {

        /**
         * @param {Object} options
         * @param {string}      options.xcsmOrigin     URL d origine autorisee (ex: 'https://xcsm.example.com')
         * @param {HTMLElement} options.targetFrame     Element <iframe> XCSM dans la page parente
         * @param {boolean}     [options.debug=false]  Activer les logs de debug
         */
        constructor({ xcsmOrigin, targetFrame, debug = false }) {
            this._origin      = xcsmOrigin.replace(/\/$/, '');
            this._frame       = targetFrame;
            this._debug       = debug;
            this._handlers    = {};
            this._initialized = false;

            this._onMessage = this._onMessage.bind(this);
        }

        /**
         * init()
         *
         * Demarre l ecoute des messages postMessage.
         * A appeler une seule fois apres construction.
         */
        init() {
            if (this._initialized) return;
            window.addEventListener('message', this._onMessage);
            this._initialized = true;
            this._log('XcsmBridge initialise. Origine autorisee :', this._origin);
        }

        /**
         * destroy()
         *
         * Arrete l ecoute. A appeler lors de la destruction du composant.
         */
        destroy() {
            window.removeEventListener('message', this._onMessage);
            this._initialized = false;
            this._handlers    = {};
        }

        /**
         * on()
         *
         * Enregistre un handler pour un type d evenement XCSM.
         *
         * @param {string}   eventType  Un des XCSM_EVENTS
         * @param {Function} handler    Fonction appelee avec (data, event)
         * @returns {XcsmBridge}        this (chainable)
         */
        on(eventType, handler) {
            if (!this._handlers[eventType]) {
                this._handlers[eventType] = [];
            }
            this._handlers[eventType].push(handler);
            return this;
        }

        /**
         * off()
         *
         * Supprime un handler.
         *
         * @param {string}   eventType
         * @param {Function} handler
         * @returns {XcsmBridge}
         */
        off(eventType, handler) {
            if (this._handlers[eventType]) {
                this._handlers[eventType] = this._handlers[eventType]
                    .filter(h => h !== handler);
            }
            return this;
        }

        /**
         * postToFrame()
         *
         * Envoie un message vers l iFrame XCSM.
         * Utiliser pour le ping ou pour passer des donnees a XCSM.
         *
         * @param {string} type     Type de message
         * @param {Object} [data]   Donnees supplementaires
         */
        postToFrame(type, data = {}) {
            if (!this._frame?.contentWindow) {
                this._log('[WARN] postToFrame: iFrame non disponible');
                return;
            }
            this._frame.contentWindow.postMessage({ type, data }, this._origin);
            this._log('postToFrame ->', type, data);
        }

        // =========================================================================
        // METHODES PRIVEES
        // =========================================================================

        /**
         * _onMessage()
         *
         * Intercepte tous les messages postMessage.
         * Verifie l origine (securite : ENF-06) avant tout traitement.
         *
         * @param {MessageEvent} event
         */
        _onMessage(event) {
            // --- VERIFICATION D ORIGINE : CRITIQUE POUR LA SECURITE ---
            // Ne traiter que les messages provenant du domaine XCSM autorise
            if (event.origin !== this._origin) {
                // Ignorer silencieusement les messages d origines non autorisees
                // (navigateur envoie des messages de diverses sources : extensions, etc.)
                return;
            }

            const { type, data } = event.data || {};

            if (!type) return;

            this._log('postMessage recu :', type, data);

            // Dispatcher les handlers enregistres
            const handlers = this._handlers[type] || [];
            for (const handler of handlers) {
                try {
                    handler(data, event);
                } catch (err) {
                    console.error('[XcsmBridge] Erreur dans le handler de', type, ':', err);
                }
            }

            // Emettre un CustomEvent DOM pour Alpine.js et autres ecouteurs
            // Permet d ecouter depuis n importe quel element de la page :
            // @xcsm-publish-success.window="..." dans un composant Alpine
            const domEventName = type.toLowerCase().replace(/_/g, '-');
            window.dispatchEvent(new CustomEvent(domEventName, {
                detail: { type, data },
                bubbles: true,
            }));
        }

        /**
         * _log()
         *
         * Log de debug (actif uniquement si options.debug = true).
         */
        _log(...args) {
            if (this._debug) {
                console.log('[XcsmBridge]', ...args);
            }
        }
    }

    // =========================================================================
    // API PUBLIQUE
    // =========================================================================

    /**
     * initXcsmBridge()
     *
     * Fonction utilitaire pour creer et initialiser un XcsmBridge.
     *
     * @param {Object} options  Options passees au constructeur XcsmBridge
     * @returns {XcsmBridge}    Instance initialisee
     */
    function initXcsmBridge(options) {
        const bridge = new XcsmBridge(options);
        bridge.init();
        return bridge;
    }

    // Exposition globale (utilisation sans module bundler)
    window.XcsmBridge      = XcsmBridge;
    window.initXcsmBridge  = initXcsmBridge;
    window.XCSM_EVENTS     = XCSM_EVENTS;

    // Support ESM (si charge via <script type="module">)
    if (typeof module !== 'undefined' && module.exports) {
        module.exports = { XcsmBridge, initXcsmBridge, XCSM_EVENTS };
    }

}(window));
