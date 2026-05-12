{{--
    show_xcsm_partial.blade.php
    Fragment Blade a injecter dans resources/views/courses/show.blade.php
    de Moodle-Client.

    INTEGRATION :
    Dans courses/show.blade.php, ajouter a l'endroit voulu (apres le contenu Moodle) :

        @if($xcsmEnabled ?? false)
            @include('xcsm-patches::courses.show_xcsm_partial')
        @endif

    Ou directement sans condition (le partial gere lui-meme les cas ou XCSM n'est pas actif) :

        @include('xcsm-patches::courses.show_xcsm_partial')

    Variables attendues depuis CourseController::show() (patch) :
        $xcsmEnabled      bool
        $xcsmCoursId      string|null
        $xcsmStatut       string
        $xcsmReaderUrl    string|null
        $xcsmStudioUrl    string
        $xcsmOfflineReady bool
--}}

@if($xcsmEnabled ?? false)

<section class="xcsm-course-section" aria-label="Contenu XCSM">

    <div class="xcsm-course-section__header">
        <h2 class="xcsm-course-section__title">Contenu enrichi XCSM</h2>

        {{-- Badge de statut de synchronisation --}}
        @php
            $statut    = $xcsmStatut ?? 'not_synced';
            $badgeMap  = [
                'synced'     => ['label' => 'Disponible',          'class' => 'xcsm-badge--green'],
                'syncing'    => ['label' => 'Synchronisation...',  'class' => 'xcsm-badge--yellow'],
                'error'      => ['label' => 'Erreur de sync',      'class' => 'xcsm-badge--red'],
                'not_synced' => ['label' => 'Non synchronise',     'class' => 'xcsm-badge--gray'],
            ];
            $badge = $badgeMap[$statut] ?? $badgeMap['not_synced'];
        @endphp
        <span class="xcsm-badge {{ $badge['class'] }}">{{ $badge['label'] }}</span>
    </div>

    {{-- ================================================================
         CAS 1 : Contenu XCSM disponible offline (statut = synced)
         ================================================================ --}}
    @if(($xcsmOfflineReady ?? false) && $xcsmReaderUrl)

        <div class="xcsm-course-section__content xcsm-course-section__content--ready">

            <p class="xcsm-course-section__desc">
                Ce cours dispose d'un contenu structure disponible hors ligne.
                Vous pouvez le consulter meme sans connexion internet apres la premiere ouverture.
            </p>

            <div class="xcsm-course-section__actions">

                {{-- Bouton principal : ouvrir le lecteur --}}
                <a href="{{ $xcsmReaderUrl }}"
                   class="xcsm-btn xcsm-btn--primary xcsm-btn--lg"
                   aria-label="Ouvrir le lecteur de cours XCSM">
                    Ouvrir le lecteur XCSM
                </a>

                {{-- Bouton recherche dans ce cours --}}
                @if($xcsmCoursId)
                <a href="{{ route('xcsm.recherche', ['cours_id' => $xcsmCoursId]) }}"
                   class="xcsm-btn xcsm-btn--secondary"
                   aria-label="Rechercher dans le contenu du cours">
                    Rechercher dans ce cours
                </a>
                @endif

            </div>

        </div>

    {{-- ================================================================
         CAS 2 : Synchronisation en cours
         ================================================================ --}}
    @elseif($statut === 'syncing')

        <div class="xcsm-course-section__content xcsm-course-section__content--syncing"
             role="status" aria-live="polite">
            <div class="xcsm-loader__spinner xcsm-loader__spinner--sm"></div>
            <p>Synchronisation du contenu en cours. La page se rechargera automatiquement.</p>
            {{-- Auto-refresh toutes les 5 secondes tant que le statut est 'syncing' --}}
            <script>setTimeout(() => window.location.reload(), 5000);</script>
        </div>

    {{-- ================================================================
         CAS 3 : Erreur de synchronisation
         ================================================================ --}}
    @elseif($statut === 'error')

        <div class="xcsm-course-section__content xcsm-course-section__content--error"
             role="alert">
            <p>
                La derniere synchronisation du contenu XCSM a echoue.
                Contactez votre administrateur ou essayez de rafraichir la page.
            </p>
        </div>

    {{-- ================================================================
         CAS 4 : Jamais synchronise
         ================================================================ --}}
    @else

        <div class="xcsm-course-section__content xcsm-course-section__content--empty">
            <p>Le contenu XCSM n'est pas encore disponible pour ce cours.</p>
        </div>

    @endif

    {{-- ================================================================
         SECTION ENSEIGNANT : Bouton Studio (visible pour les profs)
         ================================================================ --}}
    @can('update', $course ?? null)
    <div class="xcsm-course-section__teacher-tools">
        <a href="{{ $xcsmStudioUrl }}"
           class="xcsm-btn xcsm-btn--ghost xcsm-btn--sm"
           aria-label="Ouvrir XCSM Studio pour editer le contenu">
            XCSM Studio (enseignant)
        </a>
    </div>
    @endcan

</section>

@endif
