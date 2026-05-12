{{--
    granule-content.blade.php
    Fragment Blade retourne par XcsmReaderController::granule().

    Ce partial est inclus en reponse HTTP via l'endpoint
    GET /xcsm/reader/cours/{id}/granule/{id} quand le header Accept est application/json.
    Sinon il est rendu en HTML pur pour les navigateurs sans JavaScript.

    Variable injectee :
      $granule : XcsmGranule  (contenu_html deja purifie par HTMLPurifier lors de la sync)
--}}
<article class="xcsm-granule-content" id="xcsm-granule-{{ $granule->id }}">

    <header class="xcsm-granule-content__header">
        <h2 class="xcsm-granule-content__title">{{ $granule->titre }}</h2>

        <div class="xcsm-granule-content__meta">
            <span class="xcsm-type-badge xcsm-type-badge--{{ $granule->type_contenu }}">
                {{ ucfirst($granule->type_contenu) }}
            </span>
            @if($granule->source_pdf_page)
                <span class="xcsm-text--muted">
                    Source : p.{{ $granule->source_pdf_page }}
                </span>
            @endif
        </div>
    </header>

    {{--
        SECURITE : le contenu est purifie par HTMLPurifier dans SyncManager::insertGranule()
        avant toute insertion en base. {!! !!} est donc sur ici.
        Ne JAMAIS afficher {!! !!} sur des donnees non purifiees.
    --}}
    <div class="xcsm-granule-content__body xcsm-prose">
        {!! $granule->contenu_html !!}
    </div>

</article>
