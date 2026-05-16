{{--
    XCSM Studio — Vue iFrame Enseignant
    Route : GET /xcsm-studio/{moodleCourseId}

    Cette vue charge le frontend Next.js XCSM dans une iFrame securisee.
    Elle gere :
      - Le protocole postMessage XCSM (XCSM_READY, XCSM_PUBLISH_SUCCESS, etc.)
      - Le declenchement de la synchronisation apres publication
      - L'affichage d'un indicateur de statut de sync en temps reel
      - La securisation de l'origine postMessage (CSP + validation JS)

    Dependances :
      - Alpine.js (CDN ou bundle Moodle-Client)
      - Axios ou fetch natif
      - Layout de l'application hote (extends 'layouts.app')

    Exigences :
      - ENF-06 : Isolation des origines iFrame (X-Frame-Options / CSP)
      - EF-03  : Upload et edition de cours par l'enseignant
--}}

@extends('layouts.app')

@section('title', 'Studio XCSM — ' . e($xcsmCours?->titre ?? 'Nouveau Cours'))

@push('head')
    {{-- Content-Security-Policy pour l'iFrame : n'autoriser que le domaine XCSM --}}
    <meta http-equiv="Content-Security-Policy"
          content="frame-src {{ $xcsmFrontendUrl }}; default-src 'self'; script-src 'self' 'unsafe-inline';">
@endpush

@section('content')
<div
    x-data="xcsmStudio({
        xcsmCoursId: '{{ $xcsmCours?->remote_id ?? '' }}',
        moodleCourseId: {{ $moodleCourseId }},
        xcsmOrigin: '{{ $xcsmFrontendUrl }}',
        csrfToken: '{{ $csrfToken }}',
        triggerSyncUrl: '{{ route('xcsm.api.trigger-sync') }}',
        syncStatusUrl: '{{ route('xcsm.api.sync-status', ['xcsmCoursId' => '__ID__']) }}'
    })"
    x-init="init()"
    class="xcsm-studio-container flex flex-col"
    style="min-height: calc(100vh - 4rem); min-height: calc(100svh - 4rem); min-height: calc(100dvh - 4rem);"
>
    {{-- ===================================================================
         EN-TETE DU STUDIO
    =================================================================== --}}
    <div class="xcsm-studio-header flex items-center justify-between px-6 py-3
                bg-gradient-to-r from-indigo-700 to-blue-600 text-white shadow-md">

        <div class="flex items-center gap-3">
            <span class="text-xl font-bold tracking-wide">XCSM Studio</span>
            <span class="text-indigo-200 text-sm">|</span>
            <span class="text-indigo-100 text-sm" x-text="coursTitre || 'Chargement...'">
                {{ $xcsmCours?->titre ?? 'Nouveau cours' }}
            </span>
        </div>

        <div class="flex items-center gap-4">
            {{-- Badge de statut de synchronisation --}}
            <div x-show="syncStatus" class="xcsm-sync-badge flex items-center gap-2 px-3 py-1 rounded-full text-xs font-semibold"
                 :class="{
                     'bg-green-500 text-white':  syncStatus === 'synced',
                     'bg-yellow-400 text-gray-900': syncStatus === 'syncing' || syncStatus === 'pending',
                     'bg-red-500 text-white':    syncStatus === 'error',
                     'bg-gray-400 text-white':   syncStatus === 'not_found'
                 }">
                {{-- Icone animee pendant la sync --}}
                <svg x-show="syncStatus === 'syncing'" class="animate-spin h-3 w-3" fill="none" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                </svg>
                <span x-text="{
                    synced:    'Synchronise',
                    syncing:   'Synchronisation...',
                    pending:   'En attente',
                    error:     'Erreur de sync',
                    not_found: 'Non synchronise'
                }[syncStatus] || syncStatus"></span>
            </div>

            {{-- Bouton de re-synchronisation manuelle --}}
            <button
                x-show="syncStatus === 'error' || syncStatus === 'synced'"
                @click="triggerManualSync()"
                :disabled="isSyncing"
                class="xcsm-btn-resync px-3 py-1 rounded text-xs bg-white bg-opacity-20
                       hover:bg-opacity-30 transition disabled:opacity-50">
                Resynchroniser
            </button>
        </div>
    </div>

    {{-- ===================================================================
         BARRE D'INFORMATION (erreur de sync)
    =================================================================== --}}
    <div x-show="syncError" x-transition
         class="bg-red-50 border-l-4 border-red-500 px-6 py-3 text-red-700 text-sm">
        <strong>Erreur de synchronisation :</strong>
        <span x-text="syncError"></span>
        <button @click="syncError = null" class="ml-4 underline text-red-500 hover:text-red-700">Fermer</button>
    </div>

    {{-- ===================================================================
         OVERLAY DE SYNCHRONISATION EN COURS
    =================================================================== --}}
    <div x-show="isSyncing && !iframeReady" x-transition
         class="absolute inset-0 bg-indigo-900 bg-opacity-80 flex flex-col items-center justify-center z-50">
        <svg class="animate-spin h-12 w-12 text-white mb-4" fill="none" viewBox="0 0 24 24">
            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
        </svg>
        <p class="text-white text-lg font-semibold">Synchronisation en cours...</p>
        <p class="text-indigo-200 text-sm mt-1">Le contenu sera disponible hors ligne dans quelques instants.</p>
    </div>

    {{-- ===================================================================
         IFRAME XCSM STUDIO (Next.js)
         Occupe tout l'espace disponible sous l'en-tete
    =================================================================== --}}
    <div class="flex-1 relative min-h-0">
        {{-- Skeleton loader pendant le chargement de l'iFrame --}}
        <div x-show="!iframeReady"
             class="absolute inset-0 bg-gray-100 animate-pulse flex items-center justify-center">
            <div class="text-center text-gray-400">
                <svg class="h-12 w-12 mx-auto mb-3 text-gray-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1"
                          d="M9.75 17L9 20l-1 1h8l-1-1-.75-3M3 13h18M5 17h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/>
                </svg>
                <p class="text-sm">Chargement de XCSM Studio...</p>
            </div>
        </div>

        {{-- iFrame principale XCSM —
             moodleCourseId est passe en parametre pour le mapping Django ↔ Moodle --}}
        <iframe
            id="xcsm-studio-iframe"
            :src="iframeUrl"
            class="w-full border-0 transition-opacity duration-300"
            :class="iframeReady ? 'opacity-100' : 'opacity-0'"
            style="height: 100%; min-height: 600px;"
            allow="clipboard-write"
            @load="onIframeLoad()"
            sandbox="allow-same-origin allow-scripts allow-forms allow-popups allow-downloads"
            title="XCSM Studio - Editeur de cours"
        ></iframe>
    </div>

</div>
@endsection

@push('scripts')
<script>
/**
 * xcsmStudio()
 *
 * Composant Alpine.js pour le Studio XCSM.
 *
 * Protocole postMessage supporte :
 *   XCSM_READY             : L'iFrame est chargee et prete
 *   XCSM_COURS_TITRE       : Titre du cours charge dans l'iFrame
 *   XCSM_PUBLISH_SUCCESS   : L'enseignant a clique Publier
 *   XCSM_GRANULE_CHANGED   : Un granule a ete modifie
 *   XCSM_QCM_COMPLETED     : Un QCM a ete soumis
 *   XCSM_HEIGHT_CHANGED    : Hauteur dynamique de l'iFrame
 *   XCSM_ERROR             : Une erreur est survenue dans l'iFrame
 */
function xcsmStudio(config) {
    return {
        // --- Etat ---
        iframeUrl:     config.xcsmCoursId
            ? `${config.xcsmOrigin}/embed/cours-edition/${config.xcsmCoursId}?moodle_course_id=${config.moodleCourseId}&moodle_origin=${encodeURIComponent(window.location.origin)}`
            : `${config.xcsmOrigin}/embed/cours-creation?moodle_course_id=${config.moodleCourseId}&moodle_origin=${encodeURIComponent(window.location.origin)}`,
        iframeReady:   false,
        isSyncing:     false,
        syncStatus:    null,
        syncError:     null,
        coursTitre:    null,
        pollInterval:  null,

        // --- Initialisation ---
        init() {
            // Ecouter les messages postMessage depuis l'iFrame XCSM
            window.addEventListener('message', (event) => this.onPostMessage(event));

            // Si un cours est deja synced, afficher son statut
            if (config.xcsmCoursId) {
                this.pollSyncStatus(config.xcsmCoursId);
            }
        },

        // --- Gestion du chargement de l'iFrame ---
        onIframeLoad() {
            // L'iFrame est chargee mais XCSM_READY confirmera qu'elle est operationnelle
            setTimeout(() => { this.iframeReady = true; }, 300);
        },

        // --- Protocole postMessage ---
        onPostMessage(event) {
            // Verification de l'origine : CRITIQUE pour la securite (ENF-06)
            if (event.origin !== config.xcsmOrigin) {
                console.warn('[XCSM Studio] Message rejete depuis origine non autorisee :', event.origin);
                return;
            }

            const { type, data } = event.data || {};

            switch (type) {
                case 'XCSM_READY':
                    this.iframeReady = true;
                    break;

                case 'XCSM_COURS_TITRE':
                    // L'iFrame nous communique le titre du cours charge
                    this.coursTitre = data?.titre || null;
                    break;

                case 'XCSM_PUBLISH_SUCCESS':
                    // L'enseignant a clique Publier dans l'editeur
                    // Declenche la synchronisation vers MySQL local
                    this.onPublishSuccess(data?.cours_id);
                    break;

                case 'XCSM_HEIGHT_CHANGED':
                    // Ajustement de la hauteur de l'iFrame (rendu dynamique)
                    if (data?.height) {
                        const iframe = document.getElementById('xcsm-studio-iframe');
                        if (iframe) iframe.style.height = Math.max(600, data.height) + 'px';
                    }
                    break;

                case 'XCSM_ERROR':
                    this.syncError = data?.message || 'Une erreur est survenue dans XCSM Studio.';
                    break;

                default:
                    // Evenements non geres — ignorer silencieusement
                    break;
            }
        },

        // --- Publication d'un cours ---
        async onPublishSuccess(xcsmCoursId) {
            if (!xcsmCoursId) return;

            this.isSyncing  = true;
            this.syncStatus = 'syncing';
            this.syncError  = null;

            try {
                const response = await fetch(config.triggerSyncUrl, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN':  config.csrfToken,
                        'Content-Type':  'application/json',
                        'Accept':        'application/json',
                    },
                    body: JSON.stringify({
                        xcsm_cours_id:    xcsmCoursId,
                        moodle_course_id: config.moodleCourseId,
                    }),
                });

                if (response.ok) {
                    // Demarrer le polling du statut de sync
                    this.pollSyncStatus(xcsmCoursId);
                } else {
                    this.syncError  = 'Erreur lors du declenchement de la synchronisation.';
                    this.syncStatus = 'error';
                    this.isSyncing  = false;
                }
            } catch (err) {
                this.syncError  = 'Impossible de contacter le serveur Moodle.';
                this.syncStatus = 'error';
                this.isSyncing  = false;
            }
        },

        // --- Polling du statut de synchronisation ---
        pollSyncStatus(xcsmCoursId) {
            if (this.pollInterval) clearInterval(this.pollInterval);

            const url = config.syncStatusUrl.replace('__ID__', xcsmCoursId);

            const poll = async () => {
                try {
                    const response = await fetch(url, {
                        headers: { 'Accept': 'application/json' }
                    });
                    const status = await response.json();

                    this.syncStatus = status.status;

                    if (status.status === 'synced') {
                        this.isSyncing = false;
                        clearInterval(this.pollInterval);
                    } else if (status.status === 'error') {
                        this.isSyncing = false;
                        this.syncError = status.error_reason || 'Echec de la synchronisation.';
                        clearInterval(this.pollInterval);
                    }
                } catch {
                    // Erreur reseau pendant le polling — continuer
                }
            };

            // Premier appel immediat, puis toutes les 3 secondes
            poll();
            this.pollInterval = setInterval(poll, 3000);
        },

        // --- Synchronisation manuelle ---
        async triggerManualSync() {
            const xcsmCoursId = '{{ $xcsmCours?->remote_id ?? '' }}';
            if (!xcsmCoursId) return;

            this.isSyncing  = true;
            this.syncStatus = 'syncing';
            this.syncError  = null;

            try {
                await fetch(`/api/xcsm/sync/${xcsmCoursId}`, {
                    headers: {
                        'X-CSRF-TOKEN': config.csrfToken,
                        'Accept':       'application/json',
                    },
                });
                this.pollSyncStatus(xcsmCoursId);
            } catch {
                this.syncError  = 'Echec du declenchement de la re-synchronisation.';
                this.syncStatus = 'error';
                this.isSyncing  = false;
            }
        },

        // Nettoyage a la destruction du composant
        destroy() {
            if (this.pollInterval) clearInterval(this.pollInterval);
            window.removeEventListener('message', this.onPostMessage);
        }
    };
}
</script>
@endpush
