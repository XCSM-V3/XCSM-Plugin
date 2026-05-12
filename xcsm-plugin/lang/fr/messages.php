<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Fichier de traduction francais — Plugin XCSM
|--------------------------------------------------------------------------
|
| Usage : __('xcsm::messages.sync_success')
|         trans('xcsm::messages.statut.synced')
|
*/

return [

    // Synchronisation
    'sync_success'      => 'Synchronisation terminee avec succes.',
    'sync_started'      => 'Synchronisation du cours planifiee.',
    'sync_error'        => 'La synchronisation a echoue. Verifiez les logs XCSM.',
    'sync_offline'      => 'Impossible de joindre l\'API XCSM. Nouvelle tentative planifiee.',

    // Statuts de cours
    'statut' => [
        'synced'     => 'Synchronise',
        'syncing'    => 'Synchronisation en cours',
        'error'      => 'Erreur',
        'not_synced' => 'Non synchronise',
    ],

    // Webhook
    'webhook_invalid'   => 'Signature webhook invalide ou expiree.',
    'webhook_received'  => 'Webhook recu et traite.',

    // Reader
    'cours_not_ready'   => 'Ce cours n\'est pas encore disponible. La synchronisation est en cours.',
    'granule_not_found' => 'Ce granule est introuvable.',
    'offline_mode'      => 'Vous etes actuellement hors ligne. Le contenu affiche provient du cache local.',

    // Admin
    'purge_success'     => 'Cours purge du cache local avec succes.',
    'purge_confirm'     => 'Supprimer ce cours du cache ? Cette action est irreversible.',
    'api_online'        => 'L\'API XCSM est en ligne.',
    'api_offline'       => 'L\'API XCSM est hors ligne.',

    // Progression
    'progression_saved' => 'Progression enregistree.',

    // Erreurs generiques
    'error_generic'     => 'Une erreur inattendue s\'est produite. Veuillez reessayer.',
    'error_auth'        => 'Vous devez etre connecte pour acceder a cette ressource.',

];
