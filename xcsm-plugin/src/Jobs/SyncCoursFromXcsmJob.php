<?php

declare(strict_types=1);

namespace Xcsm\EnricherPlugin\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Xcsm\EnricherPlugin\Exceptions\XcsmOfflineException;
use Xcsm\EnricherPlugin\Services\SyncManager;

/**
 * SyncCoursFromXcsmJob
 *
 * Job asynchrone charge de synchroniser un cours XCSM dans la base MySQL locale.
 *
 * Declenchement :
 *  - Automatique : WebhookController::handlePublish() via dispatch()
 *  - Manuel      : XcsmStudioController::triggerSync() ou XcsmAdminController::manualSync()
 *  - Cron        : SyncAllCoursCommand via dispatch()
 *
 * Mecanisme de resilience :
 *  - ShouldBeUnique : une seule sync par cours en parallele (evite doublons)
 *  - 5 tentatives maximum ($tries)
 *  - Backoff exponentiel : [60, 300, 900, 3600, 14400] secondes (1min, 5min, 15min, 1h, 4h)
 *  - Timeout : 300 secondes par tentative ($timeout)
 *  - retryUntil() : retente pendant 24h maximum au total
 *  - Si echec final : le job est deplace dans failed_jobs et le statut du cours
 *    est mis a 'error' via SyncManager::markCoursError()
 *
 * Configuration :
 *  Dans .env : QUEUE_CONNECTION=database (ou redis)
 *  Lancer le worker : php artisan queue:work --queue=xcsm
 *
 * Exigence SLO-01 : > 98% des publications syncees en < 10 minutes.
 * Exigence ENF-04 : 0 perte de donnee en cas de coupure reseau.
 */
class SyncCoursFromXcsmJob implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Nombre maximum de tentatives avant echec definitif.
     */
    public int $tries = 5;

    /**
     * Timeout maximum d'execution du job en secondes.
     * Un cours volumineux peut prendre du temps a inserer.
     */
    public int $timeout = 300; // 5 minutes

    /**
     * @param string   $xcsmCoursId    UUID du cours dans la base Django XCSM
     * @param int|null $moodleCourseId ID du cours dans Moodle-Client (pour le mapping)
     * @param string   $triggeredBy    Origine du declenchement ('webhook' | 'manual_ui' | 'manual_button' | 'cron_command')
     */
    public function __construct(
        public readonly string  $xcsmCoursId,
        public readonly ?int    $moodleCourseId = null,
        public readonly string  $triggeredBy = 'webhook',
    ) {
        // Assigner a la queue XCSM dediee
        $this->onQueue(config('xcsm.queue_name', 'xcsm'));
    }

    /**
     * Garantit l'unicite du job dans la queue.
     * Deux jobs pour le meme cours ne coexisteront pas dans la queue.
     */
    public function uniqueId(): string
    {
        return 'xcsm_sync_' . $this->xcsmCoursId;
    }

    /**
     * Logique principale du job : deleguee entierement a SyncManager.
     * Le SyncManager est injecte automatiquement par le conteneur IoC Laravel.
     *
     * @param SyncManager $syncManager Injecte par le conteneur IoC Laravel
     */
    public function handle(SyncManager $syncManager): void
    {
        Log::channel(config('xcsm.log_channel', 'xcsm'))->info(
            "[Job] Debut sync cours='{$this->xcsmCoursId}' " .
            "(tentative {$this->attempts()}/{$this->tries}, declencheur={$this->triggeredBy})"
        );

        $syncManager->syncCours($this->xcsmCoursId, $this->moodleCourseId);

        Log::channel(config('xcsm.log_channel', 'xcsm'))->info(
            "[Job] Sync terminee avec succes pour cours='{$this->xcsmCoursId}'"
        );
    }

    /**
     * Calcule le delai avant la prochaine tentative.
     * Backoff exponentiel : 1min, 5min, 15min, 1h, 4h
     *
     * @return array<int> Tableau de delais en secondes
     */
    public function backoff(): array
    {
        return [60, 300, 900, 3600, 14400];
    }

    /**
     * Retente pendant 24h maximum au total.
     */
    public function retryUntil(): ?\DateTimeInterface
    {
        return now()->addHours(24);
    }

    /**
     * Appele quand le job echoue definitivement (apres $tries tentatives).
     * Marque le cours comme 'error' dans la base locale et alerte.
     *
     * @param \Throwable $exception Exception ayant provoque le dernier echec
     */
    public function failed(\Throwable $exception): void
    {
        Log::channel(config('xcsm.log_channel', 'xcsm'))->critical(
            "[Job] ECHEC DEFINITIF sync cours='{$this->xcsmCoursId}' : " .
            $exception->getMessage(),
            [
                'xcsm_cours_id'    => $this->xcsmCoursId,
                'moodle_course_id' => $this->moodleCourseId,
                'triggered_by'     => $this->triggeredBy,
                'attempts_made'    => $this->attempts(),
                'exception'        => $exception,
            ]
        );

        // Marquer le cours en erreur dans le cache local pour alerter l'UI
        try {
            app(SyncManager::class)->markCoursError(
                xcsmCoursId: $this->xcsmCoursId,
                reason: $exception->getMessage(),
            );
        } catch (\Throwable $e) {
            // Ne pas propager une erreur dans failed() — Laravel pourrait boucler
            Log::channel(config('xcsm.log_channel', 'xcsm'))->error(
                "[Job] Erreur dans failed() : {$e->getMessage()}"
            );
        }
    }
}
