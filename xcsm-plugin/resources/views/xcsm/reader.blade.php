{{--
    reader.blade.php
    Lecteur offline XCSM — Vue principale etudiant.

    Architecture :
      - Donnees servies entierement depuis MySQL local (zero appel API pendant la lecture).
      - Alpine.js gere l'etat UI : granule actif, progression, navigation.
      - La progression est tracee via POST /xcsm/api/progression (fire-and-forget).
      - En mode offline, les IDs consultes sont bufferises dans localStorage
        et soumis en lot a la reconnexion (logique dans xcsmReader Alpine component).
      - Le Service Worker (sw.js dans public/) met en cache cette page pour offline.

    Variables Blade injectees (XcsmReaderController::show) :
      $cours              : XcsmCours avec parties.chapitres.sections.sousSections
      $granulesConsultes  : array d'int (granule_id deja consultes)
      $totalGranules      : int
      $nbConsultes        : int
      $premierGranule     : XcsmGranule|null
      $progressionPercent : float (0.0 - 100.0)
--}}
@extends('layouts.app')

@section('title', $cours->titre . ' — Lecteur XCSM')

@push('head')
    {{-- Meta pour PWA / Service Worker --}}
    <meta name="xcsm-cours-id" content="{{ $cours->remote_id }}">
@endpush

@section('content')

<div
    id="xcsm-reader"
    class="xcsm-reader"
    x-data="xcsmReader({
        coursId       : '{{ $cours->remote_id }}',
        totalGranules : {{ $totalGranules }},
        consultes     : {{ json_encode($granulesConsultes) }},
        premierGranuleId: {{ $premierGranule ? $premierGranule->id : 'null' }},
    })"
    x-init="init()"
>

    {{-- ================================================================
         BARRE DE NAVIGATION SUPERIEURE
         ================================================================ --}}
    <header class="xcsm-reader__header">
        <div class="xcsm-reader__header-left">
            <a href="{{ url()->previous() }}" class="xcsm-btn xcsm-btn--ghost" aria-label="Retour">
                &larr; Retour
            </a>
            <h1 class="xcsm-reader__title">{{ $cours->titre }}</h1>
        </div>

        <div class="xcsm-reader__header-right">
            {{-- Barre de progression --}}
            <div class="xcsm-progress-bar" role="progressbar"
                 :aria-valuenow="progressPercent"
                 aria-valuemin="0" aria-valuemax="100">
                <div class="xcsm-progress-bar__fill"
                     :style="'width: ' + progressPercent + '%'"></div>
            </div>
            <span class="xcsm-progress-label" x-text="progressPercent + '%'"></span>

            {{-- Indicateur connexion --}}
            <span class="xcsm-status-badge"
                  :class="isOnline ? 'xcsm-status-badge--online' : 'xcsm-status-badge--offline'"
                  x-text="isOnline ? 'En ligne' : 'Hors ligne'"></span>

            {{-- Recherche inline --}}
            <div class="xcsm-reader__search">
                <input type="search"
                       x-model="searchQuery"
                       @input.debounce.400ms="searchInline()"
                       placeholder="Rechercher dans le cours..."
                       class="xcsm-input"
                       aria-label="Rechercher dans le cours">
            </div>
        </div>
    </header>

    {{-- ================================================================
         LAYOUT PRINCIPAL : table des matieres + contenu
         ================================================================ --}}
    <div class="xcsm-reader__body">

        {{-- ----------------------------------------------------------------
             PANNEAU GAUCHE : Table des matieres
             ---------------------------------------------------------------- --}}
        <aside class="xcsm-reader__toc" :class="tocOpen ? '' : 'xcsm-reader__toc--closed'">

            <button class="xcsm-reader__toc-toggle"
                    @click="tocOpen = !tocOpen"
                    :aria-expanded="tocOpen"
                    aria-label="Basculer la table des matieres">
                <span x-text="tocOpen ? '&laquo;' : '&raquo;'"></span>
            </button>

            <div class="xcsm-reader__toc-content" x-show="tocOpen">
                <h2 class="xcsm-reader__toc-heading">Table des matieres</h2>

                {{-- Boucle hierarchique Blade sur les donnees MySQL locales --}}
                @foreach($cours->parties as $partie)
                <div class="xcsm-toc-partie">

                    {{-- Niveau 1 : Partie --}}
                    <button class="xcsm-toc-partie__header"
                            @click="togglePartie({{ $partie->id }})"
                            :aria-expanded="openParties.includes({{ $partie->id }})">
                        <span class="xcsm-toc-numero">P{{ $partie->numero }}</span>
                        <span class="xcsm-toc-titre">{{ $partie->titre }}</span>
                        <span class="xcsm-toc-chevron" aria-hidden="true">&rsaquo;</span>
                    </button>

                    <div x-show="openParties.includes({{ $partie->id }})"
                         x-collapse>

                        @foreach($partie->chapitres as $chapitre)
                        <div class="xcsm-toc-chapitre">

                            {{-- Niveau 2 : Chapitre --}}
                            <button class="xcsm-toc-chapitre__header"
                                    @click="toggleChapitre({{ $chapitre->id }})"
                                    :aria-expanded="openChapitres.includes({{ $chapitre->id }})">
                                <span class="xcsm-toc-numero">{{ $partie->numero }}.{{ $chapitre->numero }}</span>
                                <span class="xcsm-toc-titre">{{ $chapitre->titre }}</span>
                            </button>

                            <div x-show="openChapitres.includes({{ $chapitre->id }})"
                                 x-collapse>

                                @foreach($chapitre->sections as $section)
                                <div class="xcsm-toc-section">

                                    {{-- Niveau 3 : Section --}}
                                    <button class="xcsm-toc-section__header"
                                            @click="toggleSection({{ $section->id }})"
                                            :aria-expanded="openSections.includes({{ $section->id }})">
                                        <span class="xcsm-toc-titre">{{ $section->titre }}</span>
                                    </button>

                                    <div x-show="openSections.includes({{ $section->id }})"
                                         x-collapse>

                                        @foreach($section->sousSections as $sousSection)
                                        <div class="xcsm-toc-ss">

                                            {{-- Niveau 4 : Sous-Section --}}
                                            <span class="xcsm-toc-ss__titre">{{ $sousSection->titre }}</span>

                                            {{-- Granules de cette sous-section --}}
                                            @foreach($sousSection->granules as $granule)
                                            <button
                                                class="xcsm-toc-granule"
                                                :class="{
                                                    'xcsm-toc-granule--active'   : activeGranuleId === {{ $granule->id }},
                                                    'xcsm-toc-granule--consulte' : consultes.includes({{ $granule->id }})
                                                }"
                                                @click="loadGranule({{ $granule->id }}, '{{ addslashes($granule->titre) }}')"
                                                :aria-current="activeGranuleId === {{ $granule->id }} ? 'true' : 'false'">

                                                {{-- Icone de consultation --}}
                                                <span class="xcsm-toc-granule__check"
                                                      x-show="consultes.includes({{ $granule->id }})"
                                                      aria-label="Consulte">&#10003;</span>

                                                <span class="xcsm-toc-granule__titre">
                                                    {{ $granule->titre }}
                                                </span>
                                            </button>
                                            @endforeach

                                        </div>
                                        @endforeach

                                    </div>{{-- fin sections --}}
                                </div>
                                @endforeach

                            </div>{{-- fin chapitres --}}
                        </div>
                        @endforeach

                    </div>{{-- fin parties --}}
                </div>
                @endforeach

            </div>{{-- fin toc-content --}}
        </aside>

        {{-- ----------------------------------------------------------------
             ZONE PRINCIPALE : contenu du granule actif
             ---------------------------------------------------------------- --}}
        <main class="xcsm-reader__main" role="main">

            {{-- Fil d'Ariane --}}
            <nav class="xcsm-breadcrumb" aria-label="Position dans le cours">
                <span x-text="breadcrumb" class="xcsm-breadcrumb__text"></span>
            </nav>

            {{-- Resultats de recherche inline (masques si vide) --}}
            <div class="xcsm-search-results"
                 x-show="searchResults.length > 0"
                 x-transition>
                <h3 class="xcsm-search-results__title">
                    Resultats (<span x-text="searchResults.length"></span>)
                </h3>
                <template x-for="res in searchResults" :key="res.id">
                    <button class="xcsm-search-result-item"
                            @click="loadGranule(res.id, res.titre); searchResults = []">
                        <strong x-text="res.titre"></strong>
                        <p x-text="res.extrait" class="xcsm-search-result-item__extrait"></p>
                    </button>
                </template>
            </div>

            {{-- Indicateur de chargement --}}
            <div class="xcsm-loader" x-show="loading" role="status" aria-live="polite">
                <div class="xcsm-loader__spinner"></div>
                <span>Chargement...</span>
            </div>

            {{-- Contenu du granule actif --}}
            <article class="xcsm-granule-content"
                     x-show="!loading"
                     x-transition:enter="xcsm-fade-in">

                {{-- Titre du granule --}}
                <h2 class="xcsm-granule-content__title"
                    x-text="activeGranuleTitre || '{{ $premierGranule?->titre ?? 'Selectionnez un granule' }}'">
                </h2>

                {{-- Contenu HTML du granule (rendu safe — purifie par HTMLPurifier) --}}
                <div class="xcsm-granule-content__body"
                     x-html="activeGranuleHtml"
                     id="xcsm-granule-body">
                    @if($premierGranule)
                        {!! $premierGranule->contenu_html !!}
                    @else
                        <p class="xcsm-empty-state">
                            Ce cours ne contient pas encore de contenu synchronise.
                        </p>
                    @endif
                </div>

                {{-- Navigation entre granules --}}
                <nav class="xcsm-granule-nav" aria-label="Navigation entre granules">
                    <button class="xcsm-btn xcsm-btn--secondary"
                            @click="prevGranule()"
                            :disabled="!hasPrev"
                            aria-label="Granule precedent">
                        &larr; Precedent
                    </button>

                    <span class="xcsm-granule-nav__position"
                          x-text="'Granule ' + currentGranuleIndex + ' / ' + granulesList.length">
                    </span>

                    <button class="xcsm-btn xcsm-btn--primary"
                            @click="nextGranule()"
                            :disabled="!hasNext"
                            aria-label="Granule suivant">
                        Suivant &rarr;
                    </button>
                </nav>

            </article>

        </main>{{-- fin main --}}
    </div>{{-- fin body --}}

</div>{{-- fin xcsm-reader --}}

@endsection

{{-- ============================================================================
     JAVASCRIPT ALPINE.JS — Composant xcsmReader
     ============================================================================ --}}
@push('scripts')
<script>
/*
 * xcsmReader — Composant Alpine.js du lecteur offline XCSM.
 *
 * Responsabilites :
 *  - Gerer l'etat UI : granule actif, navigation, TOC ouvert/ferme.
 *  - Charger le contenu d'un granule via fetch (partial HTML).
 *  - Tracker la progression (POST /xcsm/api/progression fire-and-forget).
 *  - Bufferiser les consultations en localStorage quand offline.
 *  - Soumettre le buffer a la reconnexion.
 *  - Recherche FULLTEXT inline (debounce 400ms).
 */
function xcsmReader({ coursId, totalGranules, consultes, premierGranuleId }) {
    return {
        // --- Etat navigation ---
        coursId          : coursId,
        totalGranules    : totalGranules,
        consultes        : consultes,          // array de granule_id (int)
        activeGranuleId  : premierGranuleId,
        activeGranuleTitre: '',
        activeGranuleHtml: '',
        currentGranuleIndex: 1,
        granulesList     : [],                 // Liste ordonnee des IDs de granules
        loading          : false,
        tocOpen          : true,
        openParties      : [],
        openChapitres    : [],
        openSections     : [],
        breadcrumb       : '',
        searchQuery      : '',
        searchResults    : [],
        isOnline         : navigator.onLine,

        // Buffer offline : granule_ids consultes hors-ligne en attente de sync
        offlineBuffer    : [],

        // -----------------------------------------------------------------------
        // init() : appellee par x-init apres rendu DOM
        // -----------------------------------------------------------------------
        init() {
            // Construction de la liste ordonnee des granules depuis le DOM (TOC)
            this.granulesList = Array.from(
                document.querySelectorAll('.xcsm-toc-granule')
            ).map(el => parseInt(el.dataset.granuleId || 0)).filter(Boolean);

            // Restauration du buffer offline depuis localStorage
            const stored = localStorage.getItem('xcsm_offline_buffer_' + this.coursId);
            if (stored) {
                this.offlineBuffer = JSON.parse(stored);
            }

            // Ecoute des evenements reseau
            window.addEventListener('online',  () => {
                this.isOnline = true;
                this.flushOfflineBuffer();
            });
            window.addEventListener('offline', () => {
                this.isOnline = false;
            });

            // A la reconnexion initiale, flush le buffer si des entrees existent
            if (this.isOnline && this.offlineBuffer.length > 0) {
                this.flushOfflineBuffer();
            }

            // Ouvre automatiquement la premiere partie et le premier chapitre
            document.querySelectorAll('.xcsm-toc-partie').forEach((el, i) => {
                if (i === 0) {
                    const partieId = parseInt(el.dataset.partieId || 0);
                    if (partieId) this.openParties.push(partieId);
                }
            });
        },

        // -----------------------------------------------------------------------
        // loadGranule(id, titre) : charge le contenu d'un granule
        // -----------------------------------------------------------------------
        async loadGranule(granuleId, titre) {
            if (this.activeGranuleId === granuleId) return;

            this.loading          = true;
            this.activeGranuleId  = granuleId;
            this.activeGranuleTitre = titre;

            try {
                // Appel endpoint partial HTML (XcsmReaderController::granule)
                const response = await fetch(
                    `/xcsm/reader/cours/${this.coursId}/granule/${granuleId}`,
                    {
                        headers: {
                            'X-XCSM-Partial'    : '1',
                            'Accept'            : 'application/json',
                            'X-CSRF-TOKEN'      : document.querySelector('meta[name="csrf-token"]')?.content || '',
                        }
                    }
                );

                if (! response.ok) throw new Error('Erreur HTTP ' + response.status);

                const data = await response.json();
                this.activeGranuleHtml = data.contenu_html;

                // Mise a jour de la progression
                this.markAsConsulte(granuleId);

                // Mise a jour de la position dans la liste
                const idx = this.granulesList.indexOf(granuleId);
                if (idx !== -1) this.currentGranuleIndex = idx + 1;

                // Scroll vers le haut du contenu
                document.getElementById('xcsm-granule-body')?.scrollIntoView({ behavior: 'smooth', block: 'start' });

            } catch (err) {
                // En mode offline le fetch echoue : on affiche un message
                this.activeGranuleHtml =
                    '<p class="xcsm-offline-notice">Contenu non disponible hors ligne. ' +
                    'Reconnectez-vous pour charger ce granule.</p>';
                console.warn('[XCSM Reader] Granule non charge :', err);
            } finally {
                this.loading = false;
            }
        },

        // -----------------------------------------------------------------------
        // Marquer un granule comme consulte + tracker la progression
        // -----------------------------------------------------------------------
        markAsConsulte(granuleId) {
            if (! this.consultes.includes(granuleId)) {
                this.consultes.push(granuleId);
            }

            if (this.isOnline) {
                // Envoi immediat fire-and-forget
                fetch('/xcsm/api/progression', {
                    method : 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                    },
                    body: JSON.stringify({ granule_id: granuleId }),
                }).catch(() => {
                    // Echec silencieux — on buffurise
                    this.bufferConsultation(granuleId);
                });
            } else {
                this.bufferConsultation(granuleId);
            }
        },

        // -----------------------------------------------------------------------
        // Buffer offline
        // -----------------------------------------------------------------------
        bufferConsultation(granuleId) {
            if (! this.offlineBuffer.includes(granuleId)) {
                this.offlineBuffer.push(granuleId);
                localStorage.setItem(
                    'xcsm_offline_buffer_' + this.coursId,
                    JSON.stringify(this.offlineBuffer)
                );
            }
        },

        async flushOfflineBuffer() {
            if (this.offlineBuffer.length === 0) return;

            const buffer = [...this.offlineBuffer];
            for (const granuleId of buffer) {
                try {
                    await fetch('/xcsm/api/progression', {
                        method : 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                        },
                        body: JSON.stringify({ granule_id: granuleId }),
                    });
                    this.offlineBuffer = this.offlineBuffer.filter(id => id !== granuleId);
                } catch (e) {
                    break; // Pas encore online, on reessaiera
                }
            }
            localStorage.setItem(
                'xcsm_offline_buffer_' + this.coursId,
                JSON.stringify(this.offlineBuffer)
            );
        },

        // -----------------------------------------------------------------------
        // Navigation precedent / suivant
        // -----------------------------------------------------------------------
        get hasPrev() {
            return this.currentGranuleIndex > 1;
        },
        get hasNext() {
            return this.currentGranuleIndex < this.granulesList.length;
        },
        prevGranule() {
            if (this.hasPrev) {
                const id = this.granulesList[this.currentGranuleIndex - 2];
                this.loadGranule(id, '');
            }
        },
        nextGranule() {
            if (this.hasNext) {
                const id = this.granulesList[this.currentGranuleIndex];
                this.loadGranule(id, '');
            }
        },

        // -----------------------------------------------------------------------
        // Pourcentage de progression
        // -----------------------------------------------------------------------
        get progressPercent() {
            if (this.totalGranules === 0) return 0;
            return Math.round((this.consultes.length / this.totalGranules) * 100);
        },

        // -----------------------------------------------------------------------
        // Gestion de la table des matieres
        // -----------------------------------------------------------------------
        togglePartie(id) {
            this.openParties = this.openParties.includes(id)
                ? this.openParties.filter(x => x !== id)
                : [...this.openParties, id];
        },
        toggleChapitre(id) {
            this.openChapitres = this.openChapitres.includes(id)
                ? this.openChapitres.filter(x => x !== id)
                : [...this.openChapitres, id];
        },
        toggleSection(id) {
            this.openSections = this.openSections.includes(id)
                ? this.openSections.filter(x => x !== id)
                : [...this.openSections, id];
        },

        // -----------------------------------------------------------------------
        // Recherche inline FULLTEXT (debounce gere par Alpine @input.debounce)
        // -----------------------------------------------------------------------
        async searchInline() {
            const q = this.searchQuery.trim();
            if (q.length < 2) {
                this.searchResults = [];
                return;
            }
            try {
                const resp = await fetch(
                    `/xcsm/api/recherche?q=${encodeURIComponent(q)}&cours_id=${this.coursId}`,
                    { headers: { 'Accept': 'application/json' } }
                );
                const data = await resp.json();
                this.searchResults = data.resultats || [];
            } catch (e) {
                this.searchResults = [];
            }
        },
    };
}
</script>
@endpush
