<?php

declare(strict_types=1);

/**
 * Commande Artisan : xcsm:sync-all
 *
 * Ce fichier fournit une commande Artisan enregistrable dans l'application hote.
 *
 * Enregistrement dans app/Console/Kernel.php (Laravel 10) ou
 * bootstrap/app.php->withCommands() (Laravel 11) :
 *
 *   use Xcsm\EnricherPlugin\Console\Commands\SyncAllCoursCommand;
 *   // puis dans withCommands() ou $commands :
 *   SyncAllCoursCommand::class,
 *
 * Usage :
 *   php artisan xcsm:sync-all          # Synchronise tous les cours
 *   php artisan xcsm:sync-all --stale  # Re-sync les cours vieux de +60min
 *   php artisan xcsm:sync-all --error  # Re-tente les cours en erreur
 *   php artisan xcsm:sync-all --cours-id=uuid  # Un cours specifique
 */

namespace Xcsm\EnricherPlugin\Console\Commands;

use Illuminate\Console\Command;
use Xcsm\EnricherPlugin\Jobs\SyncCoursFromXcsmJob;
use Xcsm\EnricherPlugin\Models\XcsmCours;

class SyncAllCoursCommand extends Command
{
    /**
     * Signature de la commande Artisan.
     */
    protected $signature = 'xcsm:sync-all
                            {--stale   : Re-synchronise les cours vieux de plus de 60 minutes}
                            {--error   : Re-tente les cours en statut error}
                            {--cours-id= : Synchronise un seul cours par son UUID XCSM}
                            {--dry-run : Affiche ce qui serait fait sans dispatcher de jobs}';

    /**
     * Description de la commande.
     */
    protected $description = 'Synchronise les cours XCSM vers MySQL local (dispatch des jobs asynchrones).';

    /**
     * handle()
     *
     * Point d'entree de la commande.
     */
    public function handle(): int
    {
        $isDryRun = $this->option('dry-run');
        $coursId  = $this->option('cours-id');

        // --- Mode : cours specifique ---
        if ($coursId) {
            $cours = XcsmCours::where('remote_id', $coursId)->first();
            if (!$cours) {
                $this->error("Cours avec remote_id '{$coursId}' introuvable en base.");
                return Command::FAILURE;
            }
            $this->dispatchOrDryRun($cours, $isDryRun, 'manual_command');
            $this->info("Job dispatche pour le cours : {$cours->titre}");
            return Command::SUCCESS;
        }

        // --- Construction de la requete ---
        $query = XcsmCours::query();

        if ($this->option('stale')) {
            $query->where(function ($q) {
                $q->whereNull('last_synced_at')
                  ->orWhere('last_synced_at', '<', now()->subMinutes(60));
            });
            $this->info('Filtre : cours vieux de +60 minutes ou jamais synchronises.');
        } elseif ($this->option('error')) {
            $query->where('statut', 'error');
            $this->info('Filtre : cours en statut error.');
        }

        $coursList = $query->get();

        if ($coursList->isEmpty()) {
            $this->info('Aucun cours correspond aux criteres. Rien a faire.');
            return Command::SUCCESS;
        }

        $this->info("Cours trouves : {$coursList->count()}");
        $this->newLine();

        // --- Affichage du tableau en dry-run ---
        if ($isDryRun) {
            $this->table(
                ['ID', 'Titre', 'Statut', 'Derniere sync'],
                $coursList->map(fn($c) => [
                    substr($c->remote_id, 0, 8) . '...',
                    mb_substr($c->titre, 0, 40),
                    $c->statut,
                    $c->last_synced_at?->diffForHumans() ?? 'Jamais',
                ])
            );
            $this->warn('[DRY-RUN] Aucun job dispatche. Retirez --dry-run pour executer.');
            return Command::SUCCESS;
        }

        // --- Dispatch des jobs ---
        $bar = $this->output->createProgressBar($coursList->count());
        $bar->start();

        $dispatched = 0;
        foreach ($coursList as $cours) {
            $this->dispatchOrDryRun($cours, false, 'cron_command');
            $dispatched++;
            $bar->advance();
        }

        $bar->finish();
        $this->newLine(2);

        $this->info("{$dispatched} jobs dispatches sur la queue 'xcsm'.");
        $this->comment("Demarrez le worker si pas deja lance :");
        $this->comment("  php artisan queue:work --queue=xcsm --tries=5");

        return Command::SUCCESS;
    }

    /**
     * dispatchOrDryRun()
     *
     * Dispatche le job ou affiche ce qui aurait ete fait (dry-run).
     */
    private function dispatchOrDryRun(XcsmCours $cours, bool $isDryRun, string $triggeredBy): void
    {
        if ($isDryRun) {
            $this->line("  [DRY-RUN] Dispatche : {$cours->remote_id} → Moodle #{$cours->moodle_course_id}");
            return;
        }

        SyncCoursFromXcsmJob::dispatch(
            xcsmCoursId: $cours->remote_id,
            moodleCourseId: $cours->moodle_course_id,
            triggeredBy: $triggeredBy,
        );
    }
}
