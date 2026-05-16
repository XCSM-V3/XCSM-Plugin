<?php

declare(strict_types=1);

namespace Xcsm\EnricherPlugin\Console\Commands;

use Illuminate\Console\Command;
use Xcsm\EnricherPlugin\Contracts\XcsmApiContract;
use Xcsm\EnricherPlugin\Services\ApiClient;
use Xcsm\EnricherPlugin\Exceptions\XcsmOfflineException;
use Xcsm\EnricherPlugin\Exceptions\XcsmApiException;

/**
 * CheckApiContractCommand
 *
 * Vérifie la compatibilité entre le plugin et l'API Django XCSM.
 *
 * Problème résolu :
 *   Après une mise à jour de l'API Django ou du plugin, il n'existait
 *   aucun moyen de détecter une incompatibilité de contrat avant qu'une
 *   synchronisation réelle ne plante silencieusement.
 *   Cette commande permet de diagnostiquer le problème en amont.
 *
 * Usage :
 *   php artisan xcsm:check-contract
 *   php artisan xcsm:check-contract --cours-id=uuid-du-cours
 *
 * Retourne :
 *   Exit 0 si le contrat est respecté
 *   Exit 1 si des champs sont manquants ou si l'API est injoignable
 */
class CheckApiContractCommand extends Command
{
    protected $signature = 'xcsm:check-contract
                            {--cours-id= : UUID d\'un cours existant à utiliser pour le test (optionnel)}';

    protected $description = 'Vérifie la compatibilité entre le plugin et l\'API Django XCSM (contrat de champs)';

    public function handle(ApiClient $apiClient): int
    {
        $this->info('=== XCSM Contract Check — v' . XcsmApiContract::CONTRACT_VERSION . ' ===');
        $this->newLine();

        // 1. Vérifier la connectivité
        $this->line('1. Vérification de la connectivité...');
        if (!$apiClient->healthCheck()) {
            $this->error('   ✗ API XCSM injoignable : ' . config('xcsm.api_url'));
            $this->line('   → Vérifiez XCSM_API_URL et XCSM_API_TOKEN dans votre .env');
            return self::FAILURE;
        }
        $this->line('   ✓ API joignable : ' . config('xcsm.api_url'));

        // 2. Récupérer un cours de test
        $coursId = $this->option('cours-id');

        if (!$coursId) {
            $this->line('2. Récupération d\'un cours de test...');
            try {
                $liste = $apiClient->get('contenu/cours/');
                $coursId = $liste['results'][0]['id'] ?? $liste[0]['id'] ?? null;

                if (!$coursId) {
                    $this->warn('   ⚠ Aucun cours disponible dans l\'API pour tester le contrat.');
                    $this->warn('   → Utilisez --cours-id=UUID pour spécifier un cours manuellement.');
                    $this->line('   Connectivité OK, contrat non vérifié (aucun cours).');
                    return self::SUCCESS;
                }
                $this->line("   ✓ Cours de test trouvé : {$coursId}");
            } catch (XcsmOfflineException | XcsmApiException $e) {
                $this->warn('   ⚠ Impossible de lister les cours : ' . $e->getMessage());
                $this->warn('   → Utilisez --cours-id=UUID pour spécifier un cours manuellement.');
                return self::FAILURE;
            }
        } else {
            $this->line("2. Cours de test fourni : {$coursId}");
        }

        // 3. Récupérer l'arbre complet et analyser le contrat
        $this->line('3. Analyse du contrat de l\'API...');
        try {
            $arbre = $apiClient->get("contenu/cours/{$coursId}/");
        } catch (XcsmOfflineException $e) {
            $this->error('   ✗ API injoignable lors de la récupération du cours : ' . $e->getMessage());
            return self::FAILURE;
        } catch (XcsmApiException $e) {
            $this->error('   ✗ Erreur API : ' . $e->getMessage());
            $this->line('   → Vérifiez que le cours existe et que le token a les droits nécessaires.');
            return self::FAILURE;
        }

        $report = XcsmApiContract::analyzeCompatibility($arbre);

        // 4. Afficher le rapport
        $this->newLine();
        $this->line('=== Rapport de compatibilité ===');
        $this->line('  Contrat plugin : v' . $report['version']);

        if ($report['valid']) {
            $this->info('  ✓ Contrat respecté — tous les champs obligatoires sont présents.');
        } else {
            $this->error('  ✗ Contrat violé — champs manquants :');
            foreach ($report['missing'] as $field) {
                $this->error("      - {$field}");
            }
            $this->newLine();
            $this->line('  → Ces champs ont peut-être été renommés dans l\'API Django.');
            $this->line('  → Mettez à jour XcsmApiContract::GRANULE_REQUIRED_FIELDS ou');
            $this->line('    SyncManager::insertGranule() pour refléter le nouveau nom.');
        }

        if (!empty($report['unexpected'])) {
            $this->newLine();
            $this->warn('  ⚠ Champs inconnus détectés dans les granules (nouveaux champs ?) :');
            foreach ($report['unexpected'] as $field) {
                $this->warn("      + {$field}");
            }
            $this->warn('  → Envisagez d\'ajouter ces champs dans GRANULE_KNOWN_OPTIONAL_FIELDS');
            $this->warn('    ou dans la table xcsm_granules si vous souhaitez les stocker.');
        }

        $this->newLine();

        return $report['valid'] ? self::SUCCESS : self::FAILURE;
    }
}
