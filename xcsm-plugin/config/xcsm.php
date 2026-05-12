<?php

/**
 * Configuration du plugin XCSM Enricher.
 *
 * Publiable via : php artisan vendor:publish --tag=xcsm-config
 *
 * Ce fichier centralise toutes les variables d'environnement du plugin.
 * Chaque cle est documentee avec son role, sa valeur par defaut et son
 * contexte d'utilisation.
 */

return [

    // =========================================================================
    // API XCSM (backend Django)
    // =========================================================================

    /*
    |--------------------------------------------------------------------------
    | URL de base de l'API Django XCSM
    |--------------------------------------------------------------------------
    | Inclure le prefixe /api/v1. Pas de slash final.
    | Ex : http://localhost:8000/api/v1
    */
    'api_url' => env('XCSM_API_URL', 'http://localhost:8000/api/v1'),

    /*
    |--------------------------------------------------------------------------
    | Token d'authentification Bearer
    |--------------------------------------------------------------------------
    | JWT ou token statique pour s'authentifier aupres de l'API Django.
    | Generer via Django : POST /api/v1/auth/token/ avec username/password.
    */
    'api_token' => env('XCSM_API_TOKEN', ''),

    /*
    |--------------------------------------------------------------------------
    | Timeout des requetes HTTP vers l'API (en secondes)
    |--------------------------------------------------------------------------
    | Pour les cours volumineux, augmenter cette valeur.
    | Valeur recommandee en production : 30-60s.
    */
    'api_timeout' => (int) env('XCSM_API_TIMEOUT', 30),

    /*
    |--------------------------------------------------------------------------
    | Nombre maximum de retries sur les appels API
    |--------------------------------------------------------------------------
    | En cas d'erreur 5xx ou de timeout, l'ApiClient re-essaiera
    | avec un backoff exponentiel.
    */
    'api_retries' => (int) env('XCSM_API_RETRIES', 3),

    // =========================================================================
    // SECURITE — Webhooks HMAC-SHA256
    // =========================================================================

    /*
    |--------------------------------------------------------------------------
    | Secret HMAC partage avec Django XCSM
    |--------------------------------------------------------------------------
    | OBLIGATOIRE — minimum 32 caracteres aleatoires.
    | Generer avec : openssl rand -hex 32
    | Doit etre identique dans les .env de Django et de Moodle-Client.
    */
    'webhook_secret' => env('XCSM_WEBHOOK_SECRET', ''),

    /*
    |--------------------------------------------------------------------------
    | Tolerance anti-replay en secondes
    |--------------------------------------------------------------------------
    | Les webhooks dont le timestamp depasse cette tolerance sont rejetes.
    | Protection contre les attaques par rejeu.
    */
    'webhook_tolerance' => (int) env('XCSM_WEBHOOK_TOLERANCE', 300),

    // =========================================================================
    // INTERFACE UTILISATEUR — iFrame Studio (Next.js)
    // =========================================================================

    /*
    |--------------------------------------------------------------------------
    | URL du frontend Next.js XCSM
    |--------------------------------------------------------------------------
    | Utilisee pour construire l'URL de l'iFrame Studio (enseignant).
    */
    'frontend_url' => env('XCSM_FRONTEND_URL', 'http://localhost:3000'),

    /*
    |--------------------------------------------------------------------------
    | Origines autorisees pour l'iFrame (CSP frame-ancestors)
    |--------------------------------------------------------------------------
    | Separees par virgule. Inclure l'URL de Moodle-Client.
    */
    'allowed_origins' => env('XCSM_ALLOWED_ORIGINS', 'http://localhost'),

    // =========================================================================
    // QUEUE ET WORKERS
    // =========================================================================

    /*
    |--------------------------------------------------------------------------
    | Nom de la queue Laravel pour les jobs XCSM
    |--------------------------------------------------------------------------
    | Les jobs de synchronisation sont dispatches sur cette queue.
    | Lancer le worker : php artisan queue:work --queue=xcsm
    */
    'queue_name' => env('XCSM_QUEUE_NAME', 'xcsm'),

    // =========================================================================
    // SECURITE CONTENU — HTMLPurifier
    // =========================================================================

    /*
    |--------------------------------------------------------------------------
    | Activer la purification HTML (HTMLPurifier)
    |--------------------------------------------------------------------------
    | NE JAMAIS desactiver en production.
    | Desactivable uniquement en environnement de test.
    */
    'purify_html' => (bool) env('XCSM_PURIFY_HTML', true),

    /*
    |--------------------------------------------------------------------------
    | Taille maximale d'upload en megaoctets
    |--------------------------------------------------------------------------
    */
    'max_upload_mb' => (int) env('XCSM_MAX_UPLOAD_MB', 50),

    // =========================================================================
    // ROUTES
    // =========================================================================

    /*
    |--------------------------------------------------------------------------
    | Prefixe des routes du plugin
    |--------------------------------------------------------------------------
    | Toutes les routes du plugin seront prefixees par cette valeur.
    | Ex : /xcsm/studio, /xcsm/reader, /xcsm/webhook/publish
    */
    'route_prefix' => env('XCSM_ROUTE_PREFIX', 'xcsm'),

    // =========================================================================
    // LOGGING
    // =========================================================================

    /*
    |--------------------------------------------------------------------------
    | Canal de log dedie
    |--------------------------------------------------------------------------
    | Les logs du plugin sont ecrits dans ce canal.
    | Si le canal n'existe pas dans config/logging.php, le plugin
    | le cree automatiquement en tant que canal 'daily'.
    */
    'log_channel' => env('XCSM_LOG_CHANNEL', 'xcsm'),

    /*
    |--------------------------------------------------------------------------
    | Niveau de log
    |--------------------------------------------------------------------------
    */
    'log_level' => env('XCSM_LOG_LEVEL', 'info'),

    // =========================================================================
    // ADMINISTRATION
    // =========================================================================

    /*
    |--------------------------------------------------------------------------
    | Email de l'administrateur XCSM
    |--------------------------------------------------------------------------
    | Utilisé pour les notifications d'echec de synchronisation.
    */
    'admin_email' => env('XCSM_ADMIN_EMAIL', 'admin@example.com'),

    // =========================================================================
    // CACHE ET PERFORMANCE
    // =========================================================================

    /*
    |--------------------------------------------------------------------------
    | TTL du cache en secondes
    |--------------------------------------------------------------------------
    */
    'cache_ttl' => (int) env('XCSM_CACHE_TTL', 3600),

    /*
    |--------------------------------------------------------------------------
    | Nombre de granules par page dans le lecteur
    |--------------------------------------------------------------------------
    */
    'reader_granules_per_page' => (int) env('XCSM_READER_GRANULES_PER_PAGE', 10),

    // =========================================================================
    // DEBUG
    // =========================================================================

    /*
    |--------------------------------------------------------------------------
    | Mode debug du plugin
    |--------------------------------------------------------------------------
    | Active les logs detailles et les informations de debug dans les vues.
    */
    'debug' => (bool) env('XCSM_DEBUG', false),

];
