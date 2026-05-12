{{--
    recherche.blade.php
    Page de recherche FULLTEXT offline dans les granules XCSM.

    Fonctionnement :
      - La recherche est executee en MySQL FULLTEXT (mode BOOLEAN).
      - Aucun appel vers l'API Django : entierement offline.
      - Le formulaire soumet en GET pour permettre le partage d'URL.
      - Resultats paginés cote serveur (XcsmSearchController::search).

    Variables Blade injectees :
      $query            : string  (termes saisis)
      $coursId          : string|null  (filtre cours optionnel)
      $resultats        : Collection  (XcsmGranule avec relations eager-loaded)
      $coursDisponibles : Collection  (XcsmCours synced pour le selecteur)
--}}
@extends('layouts.app')

@section('title', 'Recherche XCSM' . ($query ? ' — ' . $query : ''))

@section('content')

<div class="xcsm-recherche">

    <h1 class="xcsm-recherche__title">Recherche dans les cours</h1>

    {{-- ================================================================
         FORMULAIRE DE RECHERCHE
         ================================================================ --}}
    <form class="xcsm-recherche__form"
          method="GET"
          action="{{ route('xcsm.recherche') }}"
          role="search">

        <div class="xcsm-recherche__form-row">

            {{-- Champ principal --}}
            <div class="xcsm-form-group xcsm-form-group--grow">
                <label for="xcsm-search-input" class="xcsm-label">
                    Termes de recherche
                </label>
                <input type="search"
                       id="xcsm-search-input"
                       name="q"
                       value="{{ $query }}"
                       placeholder="Ex : theoreme de Bayes, derivation, probabilites..."
                       class="xcsm-input xcsm-input--lg"
                       autofocus
                       minlength="2"
                       aria-describedby="xcsm-search-hint">
                <span id="xcsm-search-hint" class="xcsm-hint">
                    Minimum 2 caracteres. Utilisez "phrase exacte" ou mot* pour les prefixes.
                </span>
            </div>

            {{-- Filtre par cours --}}
            <div class="xcsm-form-group">
                <label for="xcsm-cours-filter" class="xcsm-label">Filtrer par cours</label>
                <select id="xcsm-cours-filter"
                        name="cours_id"
                        class="xcsm-select">
                    <option value="">Tous les cours</option>
                    @foreach($coursDisponibles as $c)
                    <option value="{{ $c->remote_id }}"
                            {{ $coursId === $c->remote_id ? 'selected' : '' }}>
                        {{ $c->titre }}
                    </option>
                    @endforeach
                </select>
            </div>

            <button type="submit" class="xcsm-btn xcsm-btn--primary xcsm-btn--lg">
                Rechercher
            </button>

        </div>
    </form>

    {{-- ================================================================
         RESULTATS
         ================================================================ --}}
    @if($query)

        @if($resultats->isEmpty())
            <div class="xcsm-recherche__no-result" role="status">
                <p>Aucun resultat pour <strong>"{{ $query }}"</strong>.</p>
                <p class="xcsm-hint">
                    Verifiez l'orthographe ou utilisez un terme plus general.
                    La recherche porte sur les titres et le contenu des granules.
                </p>
            </div>
        @else
            <div class="xcsm-recherche__results-header" role="status" aria-live="polite">
                <span class="xcsm-recherche__count">
                    {{ $resultats->count() }} resultat{{ $resultats->count() > 1 ? 's' : '' }}
                    pour <strong>"{{ $query }}"</strong>
                </span>
                @if($coursId)
                    <span class="xcsm-badge">
                        Filtre : {{ $coursDisponibles->firstWhere('remote_id', $coursId)?->titre ?? $coursId }}
                    </span>
                @endif
            </div>

            <ol class="xcsm-recherche__results" role="list">
                @foreach($resultats as $granule)
                @php
                    $partie    = $granule->sousSection?->section?->chapitre?->partie;
                    $cours     = $partie?->cours;
                    $chapitre  = $granule->sousSection?->section?->chapitre;
                    $section   = $granule->sousSection?->section;
                @endphp
                <li class="xcsm-result-item" role="listitem">

                    {{-- Breadcrumb --}}
                    <nav class="xcsm-result-item__breadcrumb" aria-label="Position">
                        @if($cours)
                            <span class="xcsm-crumb">{{ $cours->titre }}</span>
                            <span class="xcsm-crumb-sep" aria-hidden="true">&rsaquo;</span>
                        @endif
                        @if($partie)
                            <span class="xcsm-crumb">P{{ $partie->numero }} {{ $partie->titre }}</span>
                            <span class="xcsm-crumb-sep" aria-hidden="true">&rsaquo;</span>
                        @endif
                        @if($chapitre)
                            <span class="xcsm-crumb">Ch.{{ $chapitre->numero }} {{ $chapitre->titre }}</span>
                            <span class="xcsm-crumb-sep" aria-hidden="true">&rsaquo;</span>
                        @endif
                        @if($section)
                            <span class="xcsm-crumb">{{ $section->titre }}</span>
                        @endif
                    </nav>

                    {{-- Titre avec lien vers le lecteur --}}
                    <h3 class="xcsm-result-item__title">
                        @if($cours)
                            <a href="{{ route('xcsm.reader.cours.show', $cours->remote_id) }}?granule={{ $granule->id }}"
                               class="xcsm-result-item__link">
                                {{ $granule->titre }}
                            </a>
                        @else
                            {{ $granule->titre }}
                        @endif
                    </h3>

                    {{-- Extrait textuel (150 premiers caracteres du texte brut) --}}
                    <p class="xcsm-result-item__extrait">
                        {{ Str::limit($granule->contenu_texte_brut, 250) }}
                    </p>

                    {{-- Badge type de contenu --}}
                    <span class="xcsm-type-badge xcsm-type-badge--{{ $granule->type_contenu }}">
                        {{ ucfirst($granule->type_contenu) }}
                    </span>

                </li>
                @endforeach
            </ol>

        @endif

    @else
        {{-- Etat initial : aucune requete --}}
        <div class="xcsm-recherche__empty-state">
            <p>Entrez vos termes de recherche ci-dessus pour explorer le contenu des cours.</p>
            @if($coursDisponibles->isEmpty())
                <p class="xcsm-text--warning">
                    Aucun cours synchronise disponible. Contactez votre administrateur.
                </p>
            @else
                <p class="xcsm-hint">
                    {{ $coursDisponibles->count() }} cours disponible{{ $coursDisponibles->count() > 1 ? 's' : '' }}.
                </p>
            @endif
        </div>
    @endif

</div>

@endsection
