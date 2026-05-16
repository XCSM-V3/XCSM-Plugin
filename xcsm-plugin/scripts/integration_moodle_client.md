# Guide d'Integration XCSM Enricher Plugin dans Moodle-Client

Ce guide montre comment integrer le plugin XCSM dans le projet Moodle-Client (Laravel).

---

## 1. Modifications dans `courses/show.blade.php`

Afficher le Lecteur XCSM sous le contenu Moodle existant.

```blade
{{-- Dans resources/views/courses/show.blade.php --}}

@extends('layouts.app')

@section('content')
<div class="max-w-7xl mx-auto px-4 py-6">

    {{-- ... Contenu Moodle existant ... --}}

    {{-- ============================
         SECTION XCSM ENRICHER
    ============================= --}}
    @php
        // Charger le cours XCSM correspondant au cours Moodle
        $xcsmCours = \Xcsm\EnricherPlugin\Models\XcsmCours
            ::forMoodleCourse($course->id)
            ->synced()
            ->first();

        // Si synced, pre-charger toute la hierarchie en une requete (eviter N+1)
        if ($xcsmCours) {
            $xcsmCours->load('parties.chapitres.sections.sous_sections.granules');
            $xcsmGranules = $xcsmCours->allGranulesFlat();
            $granulesVus  = \Xcsm\EnricherPlugin\Models\XcsmProgression
                ::granulesVusPourUser(auth()->id(), $xcsmCours->id);
            $progression  = $xcsmCours->progressionPourUser(auth()->id());
        }
    @endphp

    @if ($xcsmCours)
    <section id="xcsm-section" class="mt-8 scroll-mt-24">
        <div class="flex items-center justify-between mb-4">
            <h2 class="text-xl font-bold text-gray-900 flex items-center gap-2">
                <span class="w-2 h-6 bg-indigo-600 rounded-full"></span>
                Contenu Structure XCSM
            </h2>
            <div class="flex items-center gap-3">
                {{-- Badge de progression --}}
                <span class="text-sm text-gray-500">
                    {{ count($granulesVus) }}/{{ $xcsmGranules->count() }} granules vus
                </span>
                {{-- Badge statut sync --}}
                <span class="text-xs px-2 py-1 rounded-full
                    {{ $xcsmCours->statut === 'synced' ? 'bg-green-100 text-green-700' : 'bg-yellow-100 text-yellow-700' }}">
                    {{ $xcsmCours->statut }}
                </span>
                {{-- Lien Studio pour l'enseignant --}}
                @can('update', $course)
                <a href="{{ route('xcsm.studio.show', ['moodleCourseId' => $course->id]) }}"
                   class="text-xs text-indigo-600 hover:underline font-medium">
                    Editer dans XCSM Studio
                </a>
                @endcan
            </div>
        </div>

        {{-- Composant Lecteur XCSM --}}
        <x-xcsm::reader
            :cours="$xcsmCours"
            :granules="$xcsmGranules"
            :granules-vus="$granulesVus"
            :progression="$progression"
            :user-id="auth()->id()"
        />
    </section>
    @else
        {{-- Cours pas encore synchronise --}}
        @can('update', $course)
        <div class="mt-8 p-4 bg-amber-50 border border-amber-200 rounded-xl flex items-center justify-between">
            <div>
                <p class="font-semibold text-amber-700">Contenu XCSM non disponible</p>
                <p class="text-sm text-amber-600">Publiez ce cours depuis XCSM Studio pour l activer.</p>
            </div>
            <a href="{{ route('xcsm.studio.show', ['moodleCourseId' => $course->id]) }}"
               class="px-4 py-2 bg-indigo-600 text-white text-sm rounded-lg hover:bg-indigo-700 transition">
                Ouvrir XCSM Studio
            </a>
        </div>
        @endcan
    @endif

</div>
@endsection
```

---

## 2. Modifications dans `resources/views/layouts/app.blade.php`

Ajouter le CSS XCSM et Alpine.js.

```blade
<head>
    {{-- ... Head existant ... --}}

    {{-- CSS XCSM Enricher Plugin --}}
    <link rel="stylesheet" href="{{ asset('vendor/xcsm/css/xcsm.css') }}">

    {{-- Alpine.js (requis pour le Lecteur et le Studio) --}}
    {{-- Si deja installe via NPM, ignorer cette ligne --}}
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
</head>
```

---

## 3. Ajout d'un lien "XCSM Studio" dans la navigation enseignant

```blade
{{-- Dans la navigation du tableau de bord enseignant --}}
@can('update', $course)
<a href="{{ route('xcsm.studio.show', ['moodleCourseId' => $course->id]) }}"
   class="flex items-center gap-2 px-4 py-2 text-sm text-indigo-700
          bg-indigo-50 rounded-lg hover:bg-indigo-100 transition">
    <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
              d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
    </svg>
    XCSM Studio
</a>
@endcan
```

---

## 4. Lien Dashboard Admin XCSM

```blade
{{-- Dans la navigation admin --}}
@role('admin')
<a href="{{ route('xcsm.admin.dashboard') }}"
   class="nav-link">
    Monitoring XCSM
</a>
@endrole
```

---

## 5. Configuration du worker Queue dans `Supervisor`

Fichier `/etc/supervisor/conf.d/xcsm-worker.conf` :

```ini
[program:xcsm-worker]
process_name=%(program_name)s_%(process_num)02d
command=php /var/www/moodle-client/artisan queue:work redis --queue=xcsm --tries=5 --timeout=300
autostart=true
autorestart=true
user=www-data
numprocs=2
redirect_stderr=true
stdout_logfile=/var/log/xcsm-worker.log
stopwaitsecs=3600
```

```bash
sudo supervisorctl reread
sudo supervisorctl update
sudo supervisorctl start xcsm-worker:*
```

---

## 6. Enregistrement de la commande Artisan dans Moodle-Client

### Laravel 11 (`bootstrap/app.php`)

```php
use Xcsm\EnricherPlugin\Console\Commands\SyncAllCoursCommand;

->withCommands([
    SyncAllCoursCommand::class,
])
```

### Laravel 10 (`app/Console/Kernel.php`)

```php
protected $commands = [
    \Xcsm\EnricherPlugin\Console\Commands\SyncAllCoursCommand::class,
];
```

Usage :

```bash
# Synchroniser tous les cours
php artisan xcsm:sync-all

# Re-sync les cours vieux de +60min
php artisan xcsm:sync-all --stale

# Re-tenter les cours en erreur
php artisan xcsm:sync-all --error

# Voir ce qui serait fait (sans executer)
php artisan xcsm:sync-all --dry-run
```

---

## 7. Planification automatique (cron) dans Laravel

Dans `app/Console/Kernel.php` ou `routes/console.php` (Laravel 11) :

```php
// Resync tous les cours vieux de +60min, toutes les 30min
$schedule->command('xcsm:sync-all --stale')->everyThirtyMinutes();

// Retente les cours en erreur toutes les heures
$schedule->command('xcsm:sync-all --error')->hourly();
```

---

## 8. Configuration XCSM Django pour l'envoi des webhooks

Ajouter dans `settings.py` de XCSM :

```python
# URL du webhook Moodle-Client
MOODLE_WEBHOOK_URL = env('MOODLE_WEBHOOK_URL', 'http://localhost/api/xcsm/webhook')

# Secret partage (doit correspondre a XCSM_WEBHOOK_SECRET dans Moodle .env)
MOODLE_WEBHOOK_SECRET = env('MOODLE_WEBHOOK_SECRET', '')

# Mapping cours XCSM -> cours Moodle (stocker lors de la creation du cours)
# Champ a ajouter au modele Cours Django :
# moodle_course_id = models.PositiveIntegerField(null=True, blank=True)
```

Fichier `xcsm/webhooks/moodle_notifier.py` (a creer dans XCSM Django) :

```python
import hmac
import hashlib
import json
import time
import logging
import requests
from django.conf import settings

logger = logging.getLogger('xcsm.webhooks')

WEBHOOK_URL    = getattr(settings, 'MOODLE_WEBHOOK_URL', '')
WEBHOOK_SECRET = getattr(settings, 'MOODLE_WEBHOOK_SECRET', '')

def _build_headers(payload_json: str) -> dict:
    """Construit les headers HMAC-SHA256 requis par WebhookVerifier Laravel."""
    timestamp      = int(time.time())
    signed_payload = f"{timestamp}.{payload_json}"
    signature      = hmac.new(
        WEBHOOK_SECRET.encode('utf-8'),
        signed_payload.encode('utf-8'),
        hashlib.sha256
    ).hexdigest()
    return {
        'Content-Type':      'application/json',
        'X-XCSM-Signature':  f'sha256={signature}',
        'X-XCSM-Timestamp':  str(timestamp),
    }

def notify_publish_success(cours_id: str, moodle_course_id: int) -> bool:
    """Notifie Moodle-Client apres la publication d'un cours."""
    if not WEBHOOK_URL or not WEBHOOK_SECRET:
        logger.warning('XCSM Webhooks: MOODLE_WEBHOOK_URL ou MOODLE_WEBHOOK_SECRET non configure.')
        return False

    payload = json.dumps({
        'event':            'XCSM_PUBLISH_SUCCESS',
        'cours_id':         str(cours_id),
        'moodle_course_id': moodle_course_id,
    })

    try:
        response = requests.post(
            WEBHOOK_URL,
            data=payload,
            headers=_build_headers(payload),
            timeout=5,
        )
        if response.status_code in (200, 201, 202):
            logger.info(f'XCSM Webhook: PUBLISH_SUCCESS envoye pour cours {cours_id}')
            return True
        else:
            logger.error(f'XCSM Webhook: reponse inattendue {response.status_code}')
            return False
    except requests.RequestException as e:
        logger.error(f'XCSM Webhook: echec envoi vers Moodle: {e}')
        return False

def notify_course_deleted(cours_id: str) -> bool:
    """Notifie Moodle-Client apres la suppression d'un cours."""
    if not WEBHOOK_URL or not WEBHOOK_SECRET:
        return False

    payload = json.dumps({
        'event':    'XCSM_COURSE_DELETED',
        'cours_id': str(cours_id),
    })

    try:
        response = requests.post(
            WEBHOOK_URL,
            data=payload,
            headers=_build_headers(payload),
            timeout=5,
        )
        return response.status_code in (200, 202, 404)
    except requests.RequestException as e:
        logger.error(f'XCSM Webhook DELETE: echec: {e}')
        return False
```

Appel depuis le signal Django post_save (dans `xcsm/signals.py`) :

```python
from django.db.models.signals import post_save
from django.dispatch import receiver
from .models import Cours
from .webhooks.moodle_notifier import notify_publish_success

@receiver(post_save, sender=Cours)
def on_cours_publie(sender, instance, **kwargs):
    """Envoie le webhook Moodle apres la publication d'un cours."""
    if instance.est_publie and instance.moodle_course_id:
        notify_publish_success(
            cours_id=str(instance.id),
            moodle_course_id=instance.moodle_course_id,
        )
```

---

## 9. Test de bout en bout

```bash
# 1. Demarrer le backend XCSM Django
cd XCSM-V2-back && python manage.py runserver 8000

# 2. Demarrer le frontend Next.js XCSM
cd xcsm-frontend && npm run dev

# 3. Demarrer Moodle-Client Laravel
cd moodle-client && php artisan serve

# 4. Demarrer le worker XCSM
cd moodle-client && php artisan queue:work --queue=xcsm --tries=5 -v

# 5. Dans le navigateur :
#    a. Se connecter en tant qu enseignant sur Moodle-Client
#    b. Aller sur /xcsm-studio/{id_du_cours}
#    c. Creer/editer un cours dans l iFrame XCSM Studio
#    d. Cliquer "Publier" dans le Studio
#    e. Verifier le webhook arrive dans les logs Laravel :
tail -f storage/logs/xcsm/sync.log | jq '.'
#    f. Attendre quelques secondes, se connecter en etudiant
#    g. Voir le Lecteur s afficher dans courses/show
#    h. Naviguer dans les granules, verifier la progression

# 6. Lancer les tests du plugin
cd XCSM-Plugin && composer test
```
