{{--
    XCSM Admin Dashboard
    Route : GET /xcsm/admin/dashboard

    Dashboard de monitoring des synchronisations XCSM.
    Affiche :
      - Statistiques globales (total cours, statuts, granules, taille cache)
      - Statut de l'API XCSM (joignable ou non)
      - Tableau des 50 derniers cours synchronises
      - Cours en erreur (prioritaire, avec message d'erreur)
      - SLOs en cours (temps de reponse, fraicheur)

    Variables :
      - $stats        : array (total_cours, cours_synced, cours_error, total_granules, ...)
      - $derniersCours : Collection<XcsmCours>
      - $coursEnErreur : Collection<XcsmCours>
--}}

@extends('layouts.app')

@section('title', 'XCSM — Dashboard Administrateur')

@section('content')
<div class="xcsm-admin-dashboard max-w-7xl mx-auto px-4 py-6">

    {{-- ===================================================================
         EN-TETE
    =================================================================== --}}
    <div class="flex items-center justify-between mb-6">
        <div>
            <h1 class="text-2xl font-bold text-gray-900">XCSM — Monitoring Synchronisation</h1>
            <p class="text-gray-500 text-sm mt-1">Vue en temps reel du cache local XCSM</p>
        </div>
        <div class="flex items-center gap-3">
            {{-- Statut API XCSM --}}
            <span class="flex items-center gap-1.5 px-3 py-1.5 rounded-full text-xs font-semibold
                         {{ $stats['api_joignable'] ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700' }}">
                <span class="h-2 w-2 rounded-full {{ $stats['api_joignable'] ? 'bg-green-500 animate-pulse' : 'bg-red-500' }}"></span>
                API XCSM {{ $stats['api_joignable'] ? 'joignable' : 'injoignable' }}
            </span>
            <span class="text-xs text-gray-400">Mis a jour : {{ now()->format('H:i:s') }}</span>
        </div>
    </div>

    {{-- ===================================================================
         CARTES DE STATISTIQUES GLOBALES
    =================================================================== --}}
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">

        <div class="xcsm-stat-card bg-white rounded-xl shadow-sm border border-gray-100 p-4">
            <div class="text-2xl font-bold text-gray-900">{{ number_format($stats['total_cours']) }}</div>
            <div class="text-xs text-gray-500 mt-1">Cours total</div>
        </div>

        <div class="xcsm-stat-card bg-white rounded-xl shadow-sm border border-green-100 p-4">
            <div class="text-2xl font-bold text-green-600">{{ number_format($stats['cours_synced']) }}</div>
            <div class="text-xs text-gray-500 mt-1">Synchronises</div>
        </div>

        <div class="xcsm-stat-card bg-white rounded-xl shadow-sm border
                    {{ $stats['cours_error'] > 0 ? 'border-red-200' : 'border-gray-100' }} p-4">
            <div class="text-2xl font-bold {{ $stats['cours_error'] > 0 ? 'text-red-600' : 'text-gray-400' }}">
                {{ number_format($stats['cours_error']) }}
            </div>
            <div class="text-xs text-gray-500 mt-1">En erreur</div>
        </div>

        <div class="xcsm-stat-card bg-white rounded-xl shadow-sm border border-gray-100 p-4">
            <div class="text-2xl font-bold text-indigo-600">{{ number_format($stats['total_granules']) }}</div>
            <div class="text-xs text-gray-500 mt-1">Granules en cache</div>
            <div class="text-xs text-gray-400 mt-0.5">
                {{ number_format($stats['taille_cache_octets'] / 1024 / 1024, 1) }} Mo
            </div>
        </div>

    </div>

    {{-- ===================================================================
         COURS EN ERREUR (section prioritaire)
    =================================================================== --}}
    @if ($coursEnErreur->isNotEmpty())
    <div class="bg-red-50 border border-red-200 rounded-xl p-4 mb-6">
        <h2 class="text-red-700 font-bold text-sm mb-3 flex items-center gap-2">
            <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                      d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
            </svg>
            {{ $coursEnErreur->count() }} cours en echec de synchronisation
        </h2>
        <div class="space-y-2">
            @foreach ($coursEnErreur as $cours)
            <div class="flex items-start justify-between bg-white rounded-lg px-4 py-3 border border-red-100">
                <div>
                    <div class="font-semibold text-sm text-gray-800">{{ $cours->titre }}</div>
                    <div class="text-xs text-red-500 mt-0.5 truncate max-w-lg">{{ $cours->error_reason }}</div>
                    <div class="text-xs text-gray-400 mt-0.5">
                        Cours Moodle #{{ $cours->moodle_course_id }}
                        &bull; XCSM: {{ $cours->remote_id }}
                    </div>
                </div>
                <a href="{{ route('xcsm.api.sync', ['xcsmCoursId' => $cours->remote_id]) }}"
                   class="ml-4 flex-shrink-0 px-3 py-1 bg-red-600 text-white text-xs rounded
                          hover:bg-red-700 transition"
                   onclick="return confirm('Declencher la re-synchronisation de ce cours ?')">
                    Resynchroniser
                </a>
            </div>
            @endforeach
        </div>
    </div>
    @endif

    {{-- ===================================================================
         TABLEAU DES DERNIERS COURS SYNCHRONISES
    =================================================================== --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="px-5 py-4 border-b border-gray-100 flex items-center justify-between">
            <h2 class="font-bold text-gray-800 text-sm">Cours synchronises (50 derniers)</h2>
            <span class="text-xs text-gray-400">
                {{ $stats['cours_syncing'] }} en cours &bull;
                {{ $stats['cours_pending'] }} en attente
            </span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 border-b border-gray-100">
                    <tr>
                        <th class="text-left px-4 py-2 text-xs text-gray-500 font-semibold">Cours</th>
                        <th class="text-left px-4 py-2 text-xs text-gray-500 font-semibold">Moodle ID</th>
                        <th class="text-left px-4 py-2 text-xs text-gray-500 font-semibold">Matiere</th>
                        <th class="text-left px-4 py-2 text-xs text-gray-500 font-semibold">Statut</th>
                        <th class="text-left px-4 py-2 text-xs text-gray-500 font-semibold">Derniere sync</th>
                        <th class="text-left px-4 py-2 text-xs text-gray-500 font-semibold">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    @forelse ($derniersCours as $cours)
                    <tr class="hover:bg-gray-50 transition">
                        <td class="px-4 py-3">
                            <div class="font-medium text-gray-800 max-w-xs truncate">{{ $cours->titre }}</div>
                            <div class="text-xs text-gray-400 font-mono">{{ substr($cours->remote_id, 0, 8) }}...</div>
                        </td>
                        <td class="px-4 py-3 text-gray-600">#{{ $cours->moodle_course_id }}</td>
                        <td class="px-4 py-3">
                            <span class="text-xs bg-indigo-50 text-indigo-700 px-2 py-0.5 rounded font-mono">
                                {{ $cours->matiere_code ?? '—' }}
                            </span>
                        </td>
                        <td class="px-4 py-3">
                            @php
                                $badgeClasses = [
                                    'synced'  => 'bg-green-100 text-green-700',
                                    'syncing' => 'bg-yellow-100 text-yellow-700',
                                    'pending' => 'bg-gray-100 text-gray-600',
                                    'error'   => 'bg-red-100 text-red-700',
                                ];
                                $badgeClass = $badgeClasses[$cours->statut] ?? 'bg-gray-100 text-gray-500';
                            @endphp
                            <span class="text-xs px-2 py-0.5 rounded-full font-semibold {{ $badgeClass }}">
                                {{ $cours->statut }}
                            </span>
                        </td>
                        <td class="px-4 py-3 text-xs text-gray-500">
                            @if ($cours->last_synced_at)
                                <span title="{{ $cours->last_synced_at->format('Y-m-d H:i:s') }}">
                                    {{ $cours->last_synced_at->diffForHumans() }}
                                </span>
                            @else
                                <span class="text-gray-300">Jamais</span>
                            @endif
                        </td>
                        <td class="px-4 py-3">
                            <a href="{{ route('xcsm.api.sync', ['xcsmCoursId' => $cours->remote_id]) }}"
                               class="text-xs text-indigo-600 hover:text-indigo-800 font-medium"
                               onclick="return confirm('Resynchroniser ce cours ?')">
                                Resync
                            </a>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="6" class="px-4 py-8 text-center text-gray-400 text-sm">
                            Aucun cours synchronise. Publiez un cours depuis XCSM Studio.
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- ===================================================================
         SLOS ET GUIDE D'UTILISATION
    =================================================================== --}}
    <div class="mt-6 grid grid-cols-1 md:grid-cols-2 gap-4">

        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4">
            <h3 class="font-bold text-sm text-gray-700 mb-3">SLOs (Objectifs de Niveau de Service)</h3>
            <div class="space-y-2 text-xs text-gray-600">
                <div class="flex justify-between">
                    <span>SLO-01 : Sync en moins de 10 min</span>
                    <span class="font-semibold text-green-600">&gt; 98%</span>
                </div>
                <div class="flex justify-between">
                    <span>SLO-02 : Lecture offline (P95)</span>
                    <span class="font-semibold text-green-600">&lt; 50ms</span>
                </div>
                <div class="flex justify-between">
                    <span>SLO-03 : Recherche FULLTEXT (P95)</span>
                    <span class="font-semibold text-green-600">&lt; 100ms</span>
                </div>
                <div class="flex justify-between">
                    <span>SLO-04 : Fraicheur (pub → dispo)</span>
                    <span class="font-semibold text-green-600">&lt; 15 min</span>
                </div>
                <div class="flex justify-between">
                    <span>SLO-05 : Disponibilite offline</span>
                    <span class="font-semibold text-green-600">100%</span>
                </div>
            </div>
        </div>

        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4">
            <h3 class="font-bold text-sm text-gray-700 mb-3">Commandes utiles</h3>
            <div class="space-y-1.5 text-xs font-mono text-gray-600 bg-gray-50 rounded p-3">
                <div># Lancer le worker XCSM</div>
                <div class="text-indigo-700">php artisan queue:work --queue=xcsm</div>
                <div class="mt-2"># Verifier les jobs en echec</div>
                <div class="text-indigo-700">php artisan queue:failed</div>
                <div class="mt-2"># Reinstaller les migrations</div>
                <div class="text-indigo-700">php artisan migrate --path=vendor/xcsm/enricher-plugin/database/migrations</div>
            </div>
        </div>

    </div>

</div>
@endsection
