{{--
    XCSM Recherche FULLTEXT Offline
    Route : GET /xcsm/recherche?q=terme&cours_id=uuid

    Affiche les resultats de recherche FULLTEXT MySQL sur les granules.
    100% offline : aucun appel reseau.

    Variables :
      - $query     : string terme recherche
      - $coursId   : string|null UUID cours filtre
      - $resultats : Collection<XcsmGranule>
      - $total     : int
--}}

@extends('layouts.app')

@section('title', 'XCSM — Recherche : ' . e($query))

@section('content')
<div class="xcsm-recherche max-w-4xl mx-auto px-4 py-6">

    {{-- Formulaire de recherche --}}
    <div class="mb-6">
        <form action="{{ route('xcsm.recherche') }}" method="GET" class="flex gap-3">
            @if ($coursId)
                <input type="hidden" name="cours_id" value="{{ $coursId }}">
            @endif
            <input
                type="search"
                name="q"
                value="{{ e($query) }}"
                placeholder="Rechercher dans les cours XCSM..."
                class="flex-1 px-4 py-2 border border-gray-300 rounded-lg text-sm
                       focus:outline-none focus:ring-2 focus:ring-indigo-400"
                autofocus
            >
            <button type="submit"
                    class="px-5 py-2 bg-indigo-600 text-white text-sm rounded-lg
                           hover:bg-indigo-700 transition font-semibold">
                Rechercher
            </button>
        </form>
    </div>

    {{-- Resultats --}}
    @if (strlen($query) >= 3)
        <div class="mb-4 text-sm text-gray-500">
            {{ $total }} resultat{{ $total > 1 ? 's' : '' }} pour <strong>"{{ e($query) }}"</strong>
            @if ($coursId) <span class="text-indigo-500">(filtre sur un cours)</span> @endif
            &bull; <span class="text-green-600 font-medium">Recherche 100% offline</span>
        </div>

        @forelse ($resultats as $granule)
            <div class="xcsm-resultat bg-white rounded-xl border border-gray-100 shadow-sm p-4 mb-3 hover:shadow-md transition">
                {{-- Fil d'Ariane --}}
                <div class="text-xs text-gray-400 mb-1">
                    {{ $granule->sousSection->section->chapitre->partie->cours->titre ?? '' }}
                    &rsaquo; {{ $granule->sousSection->section->chapitre->partie->titre ?? '' }}
                    &rsaquo; {{ $granule->sousSection->section->chapitre->titre ?? '' }}
                    &rsaquo; {{ $granule->sousSection->section->titre ?? '' }}
                </div>

                {{-- Titre du granule --}}
                <a href="/cours/{{ $granule->cours_id_cached }}#granule-{{ $granule->id }}"
                   class="text-base font-bold text-indigo-700 hover:underline">
                    {{ $granule->titre }}
                </a>

                {{-- Extrait de contenu --}}
                <p class="text-sm text-gray-600 mt-1 line-clamp-3">
                    {{ $granule->extraitTexte(300) }}
                </p>

                @if ($granule->source_pdf_page)
                    <div class="text-xs text-gray-400 mt-1.5">Page PDF : {{ $granule->source_pdf_page }}</div>
                @endif
            </div>
        @empty
            <div class="text-center py-12 text-gray-400">
                <p class="text-lg">Aucun resultat pour "{{ e($query) }}"</p>
                <p class="text-sm mt-1">Essayez des termes plus courts ou verifiez l'orthographe.</p>
            </div>
        @endforelse
    @elseif (strlen($query) > 0)
        <div class="text-center py-8 text-gray-400 text-sm">
            Veuillez saisir au moins 3 caracteres pour lancer la recherche.
        </div>
    @endif

</div>
@endsection
