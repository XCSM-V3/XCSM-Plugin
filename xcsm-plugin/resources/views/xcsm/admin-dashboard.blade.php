{{--
    admin-dashboard.blade.php
    Tableau de bord d'administration du plugin XCSM.

    Variables Blade injectees (XcsmAdminController::dashboard) :
      $statutStats    : array  ['synced' => N, 'error' => N, ...]
      $cours          : LengthAwarePaginator (XcsmCours ordres par last_synced_at desc)
      $cacheStats     : array  ['total_granules' => N, 'total_cours' => N, ...]
      $jobsEnAttente  : int
      $jobsEchoues    : int
      $apiOnline      : bool
--}}
@extends('layouts.app')

@section('title', 'Administration XCSM Plugin')

@section('content')

<div class="xcsm-admin" x-data="xcsmAdmin()" x-init="init()">

    <h1 class="xcsm-admin__title">XCSM Plugin — Tableau de bord</h1>

    {{-- ================================================================
         RANGEE DE CARTES STATISTIQUES
         ================================================================ --}}
    <div class="xcsm-admin__stats-grid">

        {{-- Statut API --}}
        <div class="xcsm-stat-card {{ $apiOnline ? 'xcsm-stat-card--green' : 'xcsm-stat-card--red' }}">
            <div class="xcsm-stat-card__label">API XCSM</div>
            <div class="xcsm-stat-card__value">{{ $apiOnline ? 'En ligne' : 'Hors ligne' }}</div>
            <div class="xcsm-stat-card__sub">{{ config('xcsm.api_url') }}</div>
        </div>

        {{-- Cours synchronises --}}
        <div class="xcsm-stat-card xcsm-stat-card--green">
            <div class="xcsm-stat-card__label">Cours synchronises</div>
            <div class="xcsm-stat-card__value">{{ $statutStats['synced'] ?? 0 }}</div>
        </div>

        {{-- Cours en erreur --}}
        <div class="xcsm-stat-card {{ ($statutStats['error'] ?? 0) > 0 ? 'xcsm-stat-card--red' : 'xcsm-stat-card--gray' }}">
            <div class="xcsm-stat-card__label">Cours en erreur</div>
            <div class="xcsm-stat-card__value">{{ $statutStats['error'] ?? 0 }}</div>
        </div>

        {{-- Granules en cache --}}
        <div class="xcsm-stat-card xcsm-stat-card--blue">
            <div class="xcsm-stat-card__label">Granules en cache</div>
            <div class="xcsm-stat-card__value">{{ number_format($cacheStats['total_granules']) }}</div>
            <div class="xcsm-stat-card__sub">{{ $cacheStats['taille_html_kb'] }} Ko HTML</div>
        </div>

        {{-- Jobs en attente --}}
        <div class="xcsm-stat-card {{ $jobsEnAttente > 0 ? 'xcsm-stat-card--yellow' : 'xcsm-stat-card--gray' }}">
            <div class="xcsm-stat-card__label">Jobs en queue</div>
            <div class="xcsm-stat-card__value">{{ $jobsEnAttente }}</div>
        </div>

        {{-- Jobs echoues --}}
        <div class="xcsm-stat-card {{ $jobsEchoues > 0 ? 'xcsm-stat-card--red' : 'xcsm-stat-card--gray' }}">
            <div class="xcsm-stat-card__label">Jobs echoues</div>
            <div class="xcsm-stat-card__value">{{ $jobsEchoues }}</div>
        </div>

    </div>

    {{-- ================================================================
         TABLEAU DES COURS
         ================================================================ --}}
    <section class="xcsm-admin__section">
        <div class="xcsm-admin__section-header">
            <h2>Cours XCSM</h2>
            <button class="xcsm-btn xcsm-btn--ghost xcsm-btn--sm"
                    @click="pingApi()"
                    :disabled="pinging">
                <span x-text="pinging ? 'Test...' : 'Tester l\'API'"></span>
            </button>
        </div>

        <div class="xcsm-table-wrapper">
            <table class="xcsm-table">
                <thead>
                    <tr>
                        <th scope="col">UUID XCSM</th>
                        <th scope="col">Titre</th>
                        <th scope="col">Moodle ID</th>
                        <th scope="col">Statut</th>
                        <th scope="col">Derniere sync</th>
                        <th scope="col" class="xcsm-table__actions">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($cours as $c)
                    <tr class="xcsm-table__row"
                        :class="syncingIds.includes('{{ $c->remote_id }}') ? 'xcsm-table__row--syncing' : ''">

                        <td class="xcsm-table__uuid">
                            <code class="xcsm-code">{{ Str::limit($c->remote_id, 18) }}</code>
                        </td>

                        <td>{{ $c->titre }}</td>

                        <td>
                            @if($c->moodle_course_id)
                                <code>#{{ $c->moodle_course_id }}</code>
                            @else
                                <span class="xcsm-text--muted">—</span>
                            @endif
                        </td>

                        <td>
                            <span class="xcsm-status-pill xcsm-status-pill--{{ $c->statut }}">
                                {{ ['synced' => 'Synchronise', 'syncing' => 'En cours', 'error' => 'Erreur', 'not_synced' => 'Non sync'][$c->statut] ?? $c->statut }}
                            </span>
                        </td>

                        <td>
                            @if($c->last_synced_at)
                                <time datetime="{{ $c->last_synced_at->toISOString() }}"
                                      title="{{ $c->last_synced_at->format('d/m/Y H:i:s') }}">
                                    {{ $c->last_synced_at->diffForHumans() }}
                                </time>
                            @else
                                <span class="xcsm-text--muted">Jamais</span>
                            @endif
                        </td>

                        <td class="xcsm-table__actions">
                            {{-- Bouton re-sync --}}
                            <button class="xcsm-btn xcsm-btn--xs xcsm-btn--secondary"
                                    @click="manualSync('{{ $c->remote_id }}')"
                                    :disabled="syncingIds.includes('{{ $c->remote_id }}')"
                                    title="Re-synchroniser ce cours">
                                Sync
                            </button>

                            {{-- Bouton voir lecteur --}}
                            @if($c->statut === 'synced')
                            <a href="{{ route('xcsm.reader.cours.show', $c->remote_id) }}"
                               class="xcsm-btn xcsm-btn--xs xcsm-btn--ghost"
                               target="_blank" rel="noopener"
                               title="Ouvrir le lecteur etudiant">
                                Lire
                            </a>
                            @endif

                            {{-- Bouton purger --}}
                            <button class="xcsm-btn xcsm-btn--xs xcsm-btn--danger"
                                    @click="purgeCours('{{ $c->remote_id }}', '{{ addslashes($c->titre) }}')"
                                    title="Supprimer du cache local">
                                Purger
                            </button>
                        </td>

                    </tr>
                    @empty
                    <tr>
                        <td colspan="6" class="xcsm-table__empty">
                            Aucun cours XCSM synchronise. Configurez un webhook dans Django XCSM.
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{-- Pagination Laravel --}}
        <div class="xcsm-admin__pagination">
            {{ $cours->links() }}
        </div>

    </section>

    {{-- ================================================================
         FLASH MESSAGE GLOBAL
         ================================================================ --}}
    <div class="xcsm-flash"
         x-show="flash.message"
         x-transition
         :class="flash.type === 'success' ? 'xcsm-flash--success' : 'xcsm-flash--error'"
         role="alert" aria-live="assertive">
        <span x-text="flash.message"></span>
        <button @click="flash.message = ''" class="xcsm-flash__close">&times;</button>
    </div>

</div>

@endsection

@push('scripts')
<script>
function xcsmAdmin() {
    return {
        syncingIds : [],
        pinging    : false,
        flash      : { message: '', type: 'success' },

        init() {},

        // Declenchement d'une sync manuelle depuis le tableau
        async manualSync(coursId) {
            this.syncingIds.push(coursId);
            try {
                const resp = await fetch(`/xcsm/admin/sync/${coursId}`, {
                    method : 'POST',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                        'Accept'      : 'application/json',
                    },
                });
                if (resp.status === 202) {
                    this.showFlash('Synchronisation de ' + coursId + ' planifiee.', 'success');
                } else {
                    this.showFlash('Echec du declenchement.', 'error');
                    this.syncingIds = this.syncingIds.filter(id => id !== coursId);
                }
            } catch (e) {
                this.showFlash('Erreur reseau.', 'error');
                this.syncingIds = this.syncingIds.filter(id => id !== coursId);
            }
        },

        // Purge d'un cours avec confirmation
        async purgeCours(coursId, titre) {
            if (! confirm(`Supprimer "${titre}" du cache local ? Cette action est irreversible.`)) return;

            try {
                const resp = await fetch(`/xcsm/admin/cours/${coursId}`, {
                    method : 'DELETE',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                        'Accept'      : 'application/json',
                    },
                });
                if (resp.ok) {
                    this.showFlash('Cours purge avec succes.', 'success');
                    setTimeout(() => window.location.reload(), 1500);
                }
            } catch (e) {
                this.showFlash('Erreur lors de la purge.', 'error');
            }
        },

        // Test de connectivite API
        async pingApi() {
            this.pinging = true;
            try {
                const resp = await fetch('/xcsm/admin/api-status');
                const data = await resp.json();
                this.showFlash(
                    data.online ? 'API XCSM en ligne.' : 'API XCSM hors ligne.',
                    data.online ? 'success' : 'error'
                );
            } catch (e) {
                this.showFlash('Impossible de tester la connexion API.', 'error');
            } finally {
                this.pinging = false;
            }
        },

        showFlash(message, type = 'success') {
            this.flash = { message, type };
            setTimeout(() => { this.flash.message = ''; }, 5000);
        },
    };
}
</script>
@endpush
