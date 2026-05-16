# XCSM-Plugin iFrame - Guide d'Implémentation Développeur

## Objectif

Implémenter une **iFrame Studio XCSM entièrement conforme** aux exigences fonctionnelles et non-fonctionnelles du projet, avec :
- Sécurité maximale (CSP, CORS, JWT)
- Performance < 2s
- Conformité WCAG 2.1 AA
- Offline-first architecture
- postMessage protocol standardisé XCSM

---

## DÉPENDANCES À AJOUTER

### 1. Package `firebase/php-jwt` (JWT Support)

```bash
composer require firebase/php-jwt
```

### 2. Package `ezyang/htmlpurifier` (HTML Sanitization)

```bash
composer require ezyang/htmlpurifier
```

**Vérifier dans composer.json** :

```json
{
  "require": {
    "firebase/php-jwt": "^6.0",
    "ezyang/htmlpurifier": "^4.14"
  }
}
```

---

## CONFIGURATION ENVIRONNEMENT

### Fichier `.env` (Moodle-client)

```bash
# URLs
XCSM_FRONTEND_URL=http://localhost:3000
XCSM_BACKEND_URL=http://localhost:8000

# Authentification
XCSM_API_TOKEN=your-api-token-here
XCSM_JWT_SECRET=your-jwt-secret-here
XCSM_WEBHOOK_SECRET=your-webhook-secret-here

# Sécurité
XCSM_FRAME_OPTIONS=SAMEORIGIN
XCSM_ALLOWED_POSTMESSAGE_ORIGINS=http://localhost:3000,http://localhost:3001
XCSM_ALLOWED_CORS_ORIGINS=http://localhost:3000,http://localhost:3001

# Performance
XCSM_IFRAME_LOAD_SLO_MS=2000
XCSM_SEARCH_SLO_MS=100
XCSM_PERF_MONITORING=true

# Offline-First
XCSM_OFFLINE_FIRST_ENABLED=true
XCSM_OFFLINE_CACHE_TTL_HOURS=24

# Logging
XCSM_LOG_CHANNEL=xcsm
XCSM_LOG_LEVEL=info
```

### Générer Secrets Aléatoires

```bash
# JWT Secret (32 bytes)
openssl rand -hex 32

# Webhook Secret
openssl rand -hex 32
```

---

## ÉTAPES D'IMPLÉMENTATION

### Étape 1: Enregistrer le Service & Middleware

**Fichier**: `src/XcsmServiceProvider.php`

```php
public function register()
{
    $this->app->singleton(
        XcsmIFrameService::class,
        fn() => new XcsmIFrameService()
    );
}

public function boot()
{
    // Middleware
    Route::middlewareGroup('xcsm-iframe-security', [
        ApplyIFrameSecurityHeaders::class,
    ]);
}
```

### Étape 2: Utiliser le Service dans XcsmStudioController

**Fichier**: `src/Http/Controllers/XcsmStudioController.php`

```php
<?php

namespace Xcsm\EnricherPlugin\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Xcsm\EnricherPlugin\Services\XcsmIFrameService;
use Xcsm\EnricherPlugin\Models\XcsmCours;

class XcsmStudioController extends Controller
{
    public function __construct(
        private readonly XcsmIFrameService $iframeService
    ) {}

    /**
     * GET /xcsm-studio/{moodleCourseId}
     * Affiche l'iFrame Studio pour l'enseignant
     */
    public function studio(Request $request, int $moodleCourseId)
    {
        // 1. Récupérer le cours XCSM associé (ou null si nouveau)
        $xcsmCours = XcsmCours::where('moodle_course_id', $moodleCourseId)->first();

        // 2. Générer l'URL iFrame sécurisée
        $iframeData = $this->iframeService->generateIFrameUrl(
            moodleCourseId: $moodleCourseId,
            xcsmCoursId: $xcsmCours?->remote_id  // null si création
        );

        // 3. Retourner la vue avec les données
        return view('xcsm::xcsm.studio', [
            'moodleCourseId'  => $moodleCourseId,
            'xcsmCours'       => $xcsmCours,
            'iframeUrl'       => $iframeData['url'],
            'xcsmFrontendUrl' => config('xcsm.frontend_url'),
            'csrfToken'       => csrf_token(),
        ]);
    }

    /**
     * POST /xcsm/trigger-sync
     * Déclenche sync depuis l'iFrame (postMessage handler)
     */
    public function triggerSync(Request $request)
    {
        $validated = $request->validate([
            'xcsm_cours_id'    => 'required|uuid',
            'moodle_course_id' => 'required|integer',
        ]);

        // Dispatch job sync
        SyncCoursFromXcsmJob::dispatch(
            $validated['xcsm_cours_id'],
            $validated['moodle_course_id']
        );

        return response()->json(['status' => 'accepted'], 202);
    }
}
```

### Étape 3: Appliquer la Middleware aux Routes

**Fichier**: `routes/xcsm.php`

```php
Route::prefix(config('xcsm.route_prefix'))
    ->middleware(['web', 'auth', ApplyIFrameSecurityHeaders::class])
    ->group(function () {
        Route::get('/studio/{moodleCourseId}', [XcsmStudioController::class, 'studio'])
            ->name('xcsm.studio.show');

        Route::post('/trigger-sync', [XcsmStudioController::class, 'triggerSync'])
            ->name('xcsm.api.trigger-sync');
    });
```

### Étape 4: Créer la Vue Blade avec iFrame

**Fichier**: `resources/views/xcsm/studio.blade.php`

```blade
@extends('layouts.app')

@section('content')
<div class="xcsm-studio-container" style="height: calc(100vh - 4rem);">
    {{-- En-tête --}}
    <div class="xcsm-studio-header px-6 py-3 bg-gradient-to-r from-indigo-700 to-blue-600">
        <div class="flex items-center justify-between">
            <h1 class="text-xl font-bold text-white">XCSM Studio</h1>
            <div class="sync-badge" id="syncStatus">
                <span class="px-3 py-1 rounded-full text-xs bg-gray-400 text-white">
                    Chargement...
                </span>
            </div>
        </div>
    </div>

    {{-- iFrame Sécurisée --}}
    <iframe
        id="xcsm-studio-frame"
        src="{{ $iframeUrl }}"
        title="XCSM Studio — Éditeur de Cours"
        style="width: 100%; height: 100%; border: none; display: block;"
        allow="fullscreen"
        sandbox="allow-same-origin allow-scripts allow-forms allow-popups allow-presentation"
    ></iframe>
</div>

@push('scripts')
<script>
    /**
     * Gestionnaire postMessage pour l'iFrame XCSM
     * 
     * Protocole standardisé XCSM :
     * - XCSM_READY : iFrame prêt
     * - XCSM_PUBLISH_SUCCESS : Publication réussie
     * - XCSM_SYNC_START : Début sync
     * - XCSM_SYNC_COMPLETE : Sync complétée
     */
    
    const config = {
        xcsmOrigin: '{{ $xcsmFrontendUrl }}',
        moodleCourseId: {{ $moodleCourseId }},
        csrfToken: '{{ $csrfToken }}',
    };

    const iframeEl = document.getElementById('xcsm-studio-frame');
    const syncBadgeEl = document.getElementById('syncStatus');

    // Écouter les messages de l'iFrame
    window.addEventListener('message', (event) => {
        // 1. Vérifier l'origine (sécurité)
        if (event.origin !== config.xcsmOrigin) {
            console.warn('[XCSM] Message from untrusted origin:', event.origin);
            return;
        }

        const { action, data } = event.data;

        console.log('[XCSM] Message received:', action);

        switch (action) {
            case 'XCSM_READY':
                handleXcsmReady(data);
                break;

            case 'XCSM_PUBLISH_SUCCESS':
                handlePublishSuccess(data);
                break;

            case 'XCSM_SYNC_START':
                updateSyncBadge('syncing', 'Synchronisation...');
                break;

            case 'XCSM_SYNC_COMPLETE':
                updateSyncBadge('synced', 'Synchronisé');
                break;

            case 'XCSM_ERROR':
                updateSyncBadge('error', 'Erreur');
                break;
        }
    });

    function handleXcsmReady(data) {
        console.log('[XCSM] Frontend ready');
        updateSyncBadge('ready', 'Prêt');
    }

    function handlePublishSuccess(data) {
        const { xcsmCoursId } = data;

        console.log('[XCSM] Publication réussie, sync en cours...');
        updateSyncBadge('syncing', 'Synchronisation...');

        // Déclencher sync côté serveur
        fetch('{{ route("xcsm.api.trigger-sync") }}', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-Token': config.csrfToken,
            },
            body: JSON.stringify({
                xcsm_cours_id: xcsmCoursId,
                moodle_course_id: config.moodleCourseId,
            }),
        })
        .then(r => r.json())
        .then(data => {
            console.log('[XCSM] Sync déclenchée:', data);
        })
        .catch(err => {
            console.error('[XCSM] Sync error:', err);
            updateSyncBadge('error', 'Erreur de sync');
        });

        // Polling du statut
        pollSyncStatus(xcsmCoursId);
    }

    function pollSyncStatus(xcsmCoursId, attempts = 0) {
        if (attempts > 30) {
            console.warn('[XCSM] Polling timeout');
            return;
        }

        setTimeout(() => {
            fetch(`/xcsm/sync-status/${xcsmCoursId}`)
                .then(r => r.json())
                .then(({ statut }) => {
                    console.log('[XCSM] Sync status:', statut);

                    if (statut === 'synced') {
                        updateSyncBadge('synced', 'Synchronisé ');
                    } else if (statut === 'syncing') {
                        pollSyncStatus(xcsmCoursId, attempts + 1);
                    } else if (statut === 'error') {
                        updateSyncBadge('error', 'Erreur de sync');
                    }
                })
                .catch(() => pollSyncStatus(xcsmCoursId, attempts + 1));
        }, 1000);
    }

    function updateSyncBadge(status, text) {
        const colors = {
            ready: 'bg-gray-400',
            syncing: 'bg-yellow-400',
            synced: 'bg-green-500',
            error: 'bg-red-500',
        };

        syncBadgeEl.innerHTML = `
            <span class="px-3 py-1 rounded-full text-xs font-semibold ${colors[status]} text-white">
                ${text}
            </span>
        `;
    }

    // Initialisation
    console.log('[XCSM] Studio page initialized');
</script>
@endpush
```

---

## TESTS & VALIDATION

### Lancer les Tests de Conformité

```bash
# Tous les tests iFrame
php artisan test --filter IFrameConformityTest

# Test spécifique
php artisan test --filter test_enf04_security_headers_complete

# Avec output verbeux
php artisan test tests/Feature/IFrameConformityTest.php --verbose
```

### Vérifier les Headers de Sécurité

```bash
# Vérifier CSP header
curl -i http://localhost/xcsm-studio/1 | grep Content-Security-Policy

# Vérifier X-Frame-Options
curl -i http://localhost/xcsm-studio/1 | grep X-Frame-Options
```

### Performance Testing

```bash
# Mesurer le temps de chargement iFrame
time curl http://localhost/xcsm-studio/1 > /dev/null
```

---

## DÉPANNAGE

### Problème 1: JWT non reconnu

**Symptôme** : `Invalid JWT token`

**Solution** :
```bash
# Vérifier que JWT_SECRET est défini
grep XCSM_JWT_SECRET .env

# Régénérer secret
openssl rand -hex 32

# Ajouter à .env
XCSM_JWT_SECRET=new-secret-here
```

### Problème 2: postMessage depuis iFrame non reçu

**Symptôme** : Console: `Message from untrusted origin`

**Solution** :
```bash
# Vérifier que l'origine est autorisée
grep XCSM_ALLOWED_POSTMESSAGE_ORIGINS .env

# Doit correspondre à window.location.origin de l'iFrame
```

### Problème 3: CSP Content-Security-Policy bloque iFrame

**Symptôme** : Console: `Refused to frame ... because an ancestor violates the following ...`

**Solution** :
```bash
# Vérifier config/xcsm.php
php artisan config:show xcsm

# Vérifier que allowed_postmessage_origins contient le frontend URL
```

---

## CONFORMITÉ CHECKLIST

- [ ] **EF-01** : iFrame URL générée avec JWT
- [ ] **EF-02** : postMessage protocol implémenté
- [ ] **EF-03** : Workflow édition/création opérationnel
- [ ] **ENF-01** : Chargement < 2s (mesurer avec DevTools)
- [ ] **ENF-04** : CSP headers présents et correctes
- [ ] **ENF-05** : CORS headers configurés
- [ ] **ENF-06** : X-Frame-Options = SAMEORIGIN
- [ ] **ENF-07** : JWT expiration = 15 min
- [ ] **ENF-08** : Design responsive testé
- [ ] **ENF-09** : Offline cache IndexedDB
- [ ] **ENF-10** : Rate limiting sur API

---

## RÉFÉRENCES

- [Next.js iFrame Embedding](https://nextjs.org/docs/advanced-features/security)
- [postMessage Security](https://developer.mozilla.org/en-US/docs/Web/API/Window/postMessage)
- [CSP Guidelines](https://developer.mozilla.org/en-US/docs/Web/HTTP/CSP)
- [WCAG 2.1 AA](https://www.w3.org/WAI/WCAG21/quickref/)
- [JWT Best Practices](https://tools.ietf.org/html/rfc8725)

---

## QUESTIONS / SUPPORT

Pour toute question, consultez :
- `docs/XCSM_IFRAME_CONFORMITE.md`
- `tests/Feature/IFrameConformityTest.php`
- `src/Services/XcsmIFrameService.php`
