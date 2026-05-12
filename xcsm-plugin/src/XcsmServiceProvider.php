<?php

declare(strict_types=1);

namespace Xcsm\EnricherPlugin;

use Illuminate\Support\ServiceProvider;
use Xcsm\EnricherPlugin\Services\ApiClient;
use Xcsm\EnricherPlugin\Services\SyncManager;
use Xcsm\EnricherPlugin\Services\WebhookVerifier;

/**
 * XcsmServiceProvider
 *
 * Service Provider principal du plugin XCSM Enricher.
 *
 * Responsabilites :
 *  - Enregistrer les singletons dans le conteneur IoC (ApiClient, SyncManager, WebhookVerifier)
 *  - Charger les migrations, routes, vues et traductions du plugin
 *  - Publier la configuration et les assets
 *  - Enregistrer la commande Artisan xcsm:sync-all
 *  - S'assurer que le canal de log 'xcsm' existe
 *
 * Decouverte automatique : le plugin est auto-decouvert par Laravel
 * via extra.laravel.providers dans composer.json.
 */
class XcsmServiceProvider extends ServiceProvider
{
    /**
     * Chemin racine du package.
     */
    private string $packageRoot;

    /**
     * register()
     *
     * Enregistre les liaisons dans le conteneur IoC.
     * Appele AVANT boot().
     */
    public function register(): void
    {
        $this->packageRoot = dirname(__DIR__);

        // Fusionner la configuration par defaut du plugin avec celle de l'app hote
        $this->mergeConfigFrom(
            $this->packageRoot . '/config/xcsm.php',
            'xcsm'
        );

        // --- Singleton ApiClient ---
        $this->app->singleton(ApiClient::class, function ($app) {
            return new ApiClient(
                baseUrl:    config('xcsm.api_url', ''),
                token:      config('xcsm.api_token', ''),
                timeout:    config('xcsm.api_timeout', 30),
                maxRetries: config('xcsm.api_retries', 3),
            );
        });

        // --- Singleton SyncManager ---
        $this->app->singleton(SyncManager::class, function ($app) {
            return new SyncManager(
                apiClient: $app->make(ApiClient::class),
            );
        });

        // --- Singleton WebhookVerifier ---
        $this->app->singleton(WebhookVerifier::class, function ($app) {
            return new WebhookVerifier(
                secret:           config('xcsm.webhook_secret', ''),
                toleranceSeconds: config('xcsm.webhook_tolerance', 300),
            );
        });
    }

    /**
     * boot()
     *
     * Charge les ressources du plugin (migrations, routes, vues, traductions).
     * Appele APRES register().
     */
    public function boot(): void
    {
        $this->packageRoot = dirname(__DIR__);

        $this->ensureLogChannelExists();
        $this->registerMigrations();
        $this->registerRoutes();
        $this->registerViews();
        $this->registerTranslations();
        $this->registerCommands();
        $this->registerPublishables();
    }

    // =========================================================================
    // Methodes de registration
    // =========================================================================

    /**
     * Charge les fichiers de migration du plugin.
     * Les tables xcsm_* sont creees automatiquement lors de `php artisan migrate`.
     */
    private function registerMigrations(): void
    {
        $this->loadMigrationsFrom($this->packageRoot . '/database/migrations');
    }

    /**
     * Charge les routes du plugin.
     */
    private function registerRoutes(): void
    {
        $this->loadRoutesFrom($this->packageRoot . '/routes/xcsm.php');
    }

    /**
     * Charge les vues Blade du plugin sous le namespace 'xcsm'.
     * Usage dans les controllers : return view('xcsm::xcsm.studio', [...])
     */
    private function registerViews(): void
    {
        $this->loadViewsFrom($this->packageRoot . '/resources/views', 'xcsm');
    }

    /**
     * Charge les fichiers de traduction du plugin.
     * Usage : __('xcsm::messages.sync_success')
     */
    private function registerTranslations(): void
    {
        $langPath = $this->packageRoot . '/lang';
        if (is_dir($langPath)) {
            $this->loadTranslationsFrom($langPath, 'xcsm');
        }
    }

    /**
     * Enregistre les commandes Artisan du plugin.
     */
    private function registerCommands(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([
                \Xcsm\EnricherPlugin\Console\Commands\SyncAllCoursCommand::class,
            ]);
        }
    }

    /**
     * Definit les fichiers publiables via `php artisan vendor:publish`.
     */
    private function registerPublishables(): void
    {
        if ($this->app->runningInConsole()) {
            // Configuration
            $this->publishes([
                $this->packageRoot . '/config/xcsm.php' => config_path('xcsm.php'),
            ], 'xcsm-config');

            // Vues Blade (pour customisation par l'app hote)
            $this->publishes([
                $this->packageRoot . '/resources/views' => resource_path('views/vendor/xcsm'),
            ], 'xcsm-views');

            // Assets publics (CSS, JS, Service Worker)
            $this->publishes([
                $this->packageRoot . '/public' => public_path('vendor/xcsm'),
            ], 'xcsm-assets');

            // Migrations (si l'utilisateur veut les customiser)
            $this->publishes([
                $this->packageRoot . '/database/migrations' => database_path('migrations'),
            ], 'xcsm-migrations');
        }
    }

    /**
     * S'assure que le canal de log 'xcsm' existe dans la configuration.
     * S'il n'est pas defini dans config/logging.php, le plugin le cree
     * dynamiquement en tant que canal 'daily'.
     */
    private function ensureLogChannelExists(): void
    {
        $channel = config('xcsm.log_channel', 'xcsm');

        // Verifier si le canal existe deja dans la config
        if (!config("logging.channels.{$channel}")) {
            // Creer le canal dynamiquement
            config(["logging.channels.{$channel}" => [
                'driver' => 'daily',
                'path'   => storage_path("logs/{$channel}.log"),
                'level'  => config('xcsm.log_level', 'info'),
                'days'   => 14,
            ]]);
        }
    }
}
