{{--
    studio.blade.php
    Page iFrame XCSM Studio — Vue enseignant.

    Cette page integre le frontend Next.js XCSM dans une iFrame securisee.
    La communication entre l'iFrame et la page parent se fait via postMessage.

    Evenements postMessage ecoutés :
      XCSM_READY             : l'iFrame est chargee (on masque le loader)
      XCSM_PUBLISH_SUCCESS   : l'enseignant a clique "Publier" dans l'iFrame
                               -> declenche une sync via la route xcsm.api.trigger-sync
      XCSM_SAVE_DRAFT        : sauvegarde brouillon (log uniquement)
      XCSM_RESIZE            : l'iFrame demande un resize (hauteur en px)

    Securite :
      - L'origine des messages postMessage est verifiee contre XCSM_FRONTEND_URL.
      - L'iFrame est sandboxee : allow-scripts allow-same-origin allow-forms.

    Variables Blade injectees (XcsmStudioController::studio) :
      $moodleCourseId : int
      $xcsmCours      : XcsmCours|null
      $iframeUrl      : string (URL construite avec token + moodle_course_id)
      $syncStatut     : string (synced|syncing|error|not_synced)
--}}
@extends('layouts.app')

@section('title', 'XCSM Studio — Cours #' . $moodleCourseId)

@section('content')
<link rel="stylesheet" href="{{ asset('vendor/xcsm/xcsm-reader.css') }}">
<link rel="stylesheet" href="{{ asset('vendor/xcsm/css/xcsm.css') }}">

<div id="xcsm-studio"
     class="xcsm-studio"
     x-data="xcsmStudio({
         coursId        : '{{ $xcsmCours?->remote_id ?? '' }}',
         moodleCourseId : {{ $moodleCourseId }},
         syncStatut     : '{{ $syncStatut }}',
         frontendOrigin : '{{ rtrim(config('xcsm.frontend_url'), '/') }}',
         syncUrl        : '{{ route('xcsm.api.trigger-sync') }}',
         syncStatusUrl  : '{{ route('xcsm.sync-status', '__XCSM_COURS_ID__') }}',
     })"
     x-init="init()">

    {{-- ================================================================
         EN-TETE STUDIO
         ================================================================ --}}
    <div class="xcsm-studio__header">
        <div class="xcsm-studio__header-left">
            <h1 class="xcsm-studio__title">
                XCSM Studio
                @if($xcsmCours)
                    — {{ $xcsmCours->titre }}
                @else
                    — Nouveau cours
                @endif
            </h1>
            <span class="xcsm-studio__course-ref">Cours Moodle #{{ $moodleCourseId }}</span>
        </div>

        <div class="xcsm-studio__header-right">

            {{-- Badge statut de synchronisation --}}
            <div class="xcsm-sync-badge"
                 :class="{
                     'xcsm-sync-badge--synced'    : syncStatut === 'synced',
                     'xcsm-sync-badge--syncing'   : syncStatut === 'syncing',
                     'xcsm-sync-badge--error'     : syncStatut === 'error',
                     'xcsm-sync-badge--not-synced': syncStatut === 'not_synced',
                 }"
                 role="status"
                 aria-live="polite">
                <span class="xcsm-sync-badge__dot"></span>
                <span x-text="{
                    'synced'    : 'Synchronise',
                    'syncing'   : 'Synchronisation...',
                    'error'     : 'Erreur de sync',
                    'not_synced': 'Non synchronise',
                }[syncStatut] || syncStatut"></span>
            </div>

            {{-- Bouton sync manuelle (visible si statut error ou not_synced) --}}
            @if($xcsmCours)
            <button class="xcsm-btn xcsm-btn--secondary"
                    @click="triggerManualSync()"
                    :disabled="syncStatut === 'syncing'"
                    x-show="syncStatut === 'error' || syncStatut === 'not_synced'">
                Resynchroniser
            </button>
            @endif

            {{-- Bouton ouvrir le lecteur etudiant (si cours synchronise) --}}
            @if($xcsmCours && $xcsmCours->statut === 'synced')
            <a href="{{ route('xcsm.reader.cours.show', $xcsmCours->remote_id) }}"
               class="xcsm-btn xcsm-btn--ghost"
               target="_blank"
               rel="noopener">
                Voir le lecteur
            </a>
            @endif

        </div>
    </div>

    {{-- ================================================================
         MESSAGES FLASH (succes / erreur de sync)
         ================================================================ --}}
    <div class="xcsm-flash"
         x-show="flashMessage"
         x-transition
         :class="flashType === 'success' ? 'xcsm-flash--success' : 'xcsm-flash--error'"
         role="alert"
         aria-live="assertive">
        <span x-text="flashMessage"></span>
        <button @click="flashMessage = ''" class="xcsm-flash__close" aria-label="Fermer">&times;</button>
    </div>

    {{-- ================================================================
         IFRAME XCSM STUDIO (Next.js)
         ================================================================ --}}
    <div class="xcsm-studio__iframe-wrapper">

        {{-- Loader affiche pendant le chargement de l'iFrame --}}
        <div class="xcsm-studio__loader" x-show="iframeLoading" role="status">
            <div class="xcsm-loader__spinner"></div>
            <p>Chargement de XCSM Studio...</p>
        </div>

        <iframe
            id="xcsm-iframe"
            src="{{ $iframeUrl }}"
            class="xcsm-studio__iframe"
            :class="iframeLoading ? 'xcsm-studio__iframe--hidden' : ''"
            sandbox="allow-scripts allow-same-origin allow-forms allow-downloads"
            allow="clipboard-read; clipboard-write"
            title="XCSM Studio — Editeur de cours"
            @load="onIframeLoad()"
            aria-label="Interface XCSM Studio">
        </iframe>

    </div>

    {{-- Dernieres infos de sync --}}
    @if($xcsmCours && $xcsmCours->last_synced_at)
    <div class="xcsm-studio__footer">
        Derniere synchronisation reussie :
        <time datetime="{{ $xcsmCours->last_synced_at->toISOString() }}">
            {{ $xcsmCours->last_synced_at->format('d/m/Y à H:i') }}
        </time>
    </div>
    @endif

</div>

@endsection

{{-- ============================================================================
     JAVASCRIPT ALPINE.JS — Composant xcsmStudio
     ============================================================================ --}}
@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const iframe = document.getElementById('xcsm-iframe');
    const loader = document.querySelector('.xcsm-studio__loader');
    const frontendOrigin = '{{ rtrim(config('xcsm.frontend_url'), '/') }}';

    function hideStudioLoader() {
        if (loader) loader.style.display = 'none';
        if (iframe) iframe.classList.remove('xcsm-studio__iframe--hidden');
    }

    window.addEventListener('message', function (event) {
        if (event.origin !== frontendOrigin) return;
        if (event.data && event.data.type === 'XCSM_READY') {
            hideStudioLoader();
        }
    });

    if (iframe) {
        iframe.addEventListener('load', function () {
            window.setTimeout(hideStudioLoader, 1200);
        });
    }

    window.setTimeout(hideStudioLoader, 6000);
});

/*
 * xcsmStudio — Composant Alpine.js de la page Studio enseignant.
 *
 * Responsabilites :
 *  - Ecouter les messages postMessage de l'iFrame Next.js.
 *  - Declencher la synchronisation apres une publication.
 *  - Poller le statut de sync et mettre a jour le badge.
 *  - Afficher les messages flash.
 */
function xcsmStudio({ coursId, moodleCourseId, syncStatut, frontendOrigin, syncUrl, syncStatusUrl }) {
    return {
        coursId         : coursId,
        moodleCourseId  : moodleCourseId,
        syncStatut      : syncStatut,
        frontendOrigin  : frontendOrigin,
        syncUrl         : syncUrl,
        syncStatusUrl   : syncStatusUrl,
        iframeLoading   : true,
        flashMessage    : '',
        flashType       : 'success',
        pollInterval    : null,

        // -----------------------------------------------------------------------
        // init() : montage du listener postMessage et demarrage du poll
        // -----------------------------------------------------------------------
        init() {
            window.addEventListener('message', (event) => this.handlePostMessage(event));

            // Polling du statut si cours en cours de sync
            if (this.syncStatut === 'syncing' && this.coursId) {
                this.startPolling();
            }
        },

        // -----------------------------------------------------------------------
        // Gestion des messages postMessage de l'iFrame
        // -----------------------------------------------------------------------
        handlePostMessage(event) {
            // Verification de l'origine pour la securite
            if (event.origin !== this.frontendOrigin) return;

            const { type, version, payload } = event.data || {};

            // Log si version inconnue (aide au diagnostic lors des mises a jour)
            const SUPPORTED_VERSIONS = ['1.0'];
            if (version && !SUPPORTED_VERSIONS.includes(version)) {
                console.warn('[XCSM] Version protocole postMessage inconnue :', version,
                    '— versions supportees :', SUPPORTED_VERSIONS);
            }

            switch (type) {
                case 'XCSM_READY':
                    // L'iFrame est chargee et initialisee
                    this.iframeLoading = false;
                    break;

                case 'XCSM_PUBLISH_SUCCESS':
                    // L'enseignant a publie un cours dans XCSM Studio
                    // On met a jour le coursId si c'est un nouveau cours
                    if (payload?.cours_id) {
                        this.coursId = payload.cours_id;
                    }
                    this.triggerSync(this.coursId);
                    break;

                case 'XCSM_SAVE_DRAFT':
                    // Sauvegarde brouillon : pas de sync necessaire
                    this.showFlash('Brouillon sauvegarde.', 'success');
                    break;

                case 'XCSM_RESIZE':
                    // Redimensionnement de l'iFrame selon le contenu
                    if (payload?.height) {
                        const iframe = document.getElementById('xcsm-iframe');
                        if (iframe) iframe.style.height = payload.height + 'px';
                    }
                    break;

                case 'XCSM_ERROR':
                    this.showFlash('Erreur dans XCSM Studio : ' + (payload?.message || 'inconnue'), 'error');
                    break;

                default:
                    break;
            }
        },

        // -----------------------------------------------------------------------
        // Declenchement de la synchronisation
        // -----------------------------------------------------------------------
        async triggerSync(xcsmCoursId) {
            if (! xcsmCoursId) return;

            this.syncStatut = 'syncing';

            try {
                const resp = await fetch(this.syncUrl, {
                    method : 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                    },
                    body: JSON.stringify({
                        xcsm_cours_id   : xcsmCoursId,
                        moodle_course_id: this.moodleCourseId,
                    }),
                });

                if (resp.status === 202) {
                    this.showFlash('Synchronisation lancee. Le contenu sera disponible dans quelques instants.', 'success');
                    this.startPolling();
                } else {
                    this.syncStatut = 'error';
                    this.showFlash('Echec du lancement de la synchronisation.', 'error');
                }
            } catch (e) {
                this.syncStatut = 'error';
                this.showFlash('Erreur reseau lors du declenchement de la sync.', 'error');
            }
        },

        // -----------------------------------------------------------------------
        // Invalidation du cache Service Worker apres sync reussie (ENF-09)
        // -----------------------------------------------------------------------
        invalidateSwCache(xcsmCoursId) {
            if ('serviceWorker' in navigator && navigator.serviceWorker.controller) {
                navigator.serviceWorker.controller.postMessage({
                    type    : 'XCSM_INVALIDATE_COURS',
                    coursId : xcsmCoursId,
                });
            }
        },

        // Sync manuelle depuis le bouton de la page
        triggerManualSync() {
            if (this.coursId) {
                this.triggerSync(this.coursId);
            }
        },

        // -----------------------------------------------------------------------
        // Polling du statut de synchronisation (toutes les 3 secondes)
        // -----------------------------------------------------------------------
        startPolling() {
            if (this.pollInterval) clearInterval(this.pollInterval);

            this.pollInterval = setInterval(async () => {
                if (! this.coursId) {
                    clearInterval(this.pollInterval);
                    return;
                }
                try {
                    const url = this.syncStatusUrl.replace('__XCSM_COURS_ID__', encodeURIComponent(this.coursId));
                    const resp = await fetch(url);
                    const data = await resp.json();
                    this.syncStatut = data.statut;

                    // Arret du polling quand la sync est terminee
                    if (data.statut === 'synced' || data.statut === 'error') {
                        clearInterval(this.pollInterval);
                        if (data.statut === 'synced') {
                            // Invalider le cache SW pour forcer le rechargement du contenu
                            this.invalidateSwCache(this.coursId);
                            this.showFlash('Synchronisation terminee avec succes !', 'success');
                        } else {
                            this.showFlash('La synchronisation a echoue. Verifiez les logs.', 'error');
                        }
                    }
                } catch (e) {
                    clearInterval(this.pollInterval);
                }
            }, 3000);
        },

        // -----------------------------------------------------------------------
        // Callback chargement iFrame
        // -----------------------------------------------------------------------
        onIframeLoad() {
            // L'iFrame envoie XCSM_READY via postMessage quand elle est prete.
            // On desactive le loader apres 5s en fallback si le message ne vient pas.
            setTimeout(() => { this.iframeLoading = false; }, 5000);
        },

        // -----------------------------------------------------------------------
        // Affichage des messages flash (disparait apres 5s)
        // -----------------------------------------------------------------------
        showFlash(msg, type = 'success') {
            this.flashMessage = msg;
            this.flashType    = type;
            setTimeout(() => { this.flashMessage = ''; }, 5000);
        },
    };
}
</script>
@endpush
