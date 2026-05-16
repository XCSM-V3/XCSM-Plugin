# Guide d'installation — XCSM Plugin

## Vue d'ensemble

Le plugin `xcsm/enricher-plugin` est un package Laravel Hybride Offline-First
qui integre **XCSM** (Django + MongoDB) dans **Moodle-Client** (Laravel + MySQL).

```text
Django XCSM (API REST)
       |
       | Webhook HMAC + GET /contenu/cours/{id}/
       v
xcsm/enricher-plugin (ce package)
       |
       | MySQL local (tables xcsm_*)
       v
Lecteur Blade + Alpine.js (offline)
```

---

## Prerequis

| Composant             | Version minimale       |
| --------------------- | ---------------------- |
| PHP                   | 8.1                    |
| Laravel               | 10.x ou 11.x           |
| MySQL                 | 8.0 (FULLTEXT InnoDB)  |
| Composer              | 2.x                    |
| Node.js               | 18.x (pour les assets) |
| Python                | 3.10 (cote Django)     |
| Django                | 4.x                    |
| Django REST Framework | 3.x                    |

---

## 1. Installation cote Moodle-Client (Laravel)

### 1.1 Installer le package via Composer

```bash
# Si le package est local (pendant le developpement)
composer config repositories.xcsm-plugin path /chemin/vers/xcsm-plugin
composer require xcsm/enricher-plugin:@dev

# Ou directement depuis un depot Git
composer require xcsm/enricher-plugin:^1.0
```

### 1.2 Publier la configuration

```bash
php artisan vendor:publish --tag=xcsm-config
```

Cela cree `config/xcsm.php` dans votre application.

### 1.3 Configurer le fichier `.env`

Ajouter ces variables a votre `.env` :

```dotenv
# URL de l'API Django XCSM (sans slash final)
XCSM_API_URL=http://localhost:8000/api/v1

# Token Bearer pour l'authentification API
# Generer dans Django : POST /api/v1/auth/token/ avec username/password
XCSM_API_TOKEN=votre_token_jwt_ici

# Secret HMAC partage avec Django (minimum 32 caracteres)
# Generer : php artisan tinker -> Str::random(64)
XCSM_WEBHOOK_SECRET=votre_secret_hmac_minimum_32_chars_ici

# URL du frontend Next.js XCSM (pour l'iFrame Studio)
XCSM_FRONTEND_URL=http://localhost:3000

# Email admin pour les notifications d'echec de sync
XCSM_ADMIN_EMAIL=admin@votre-domaine.cm
```

### 1.4 Executer les migrations

```bash
php artisan migrate
```

Cela cree les tables :

- `xcsm_cours`
- `xcsm_documents`
- `xcsm_parties`
- `xcsm_chapitres`
- `xcsm_sections`
- `xcsm_sous_sections`
- `xcsm_granules`   (avec index FULLTEXT)
- `xcsm_progressions`

### 1.5 Appliquer le patch sur la table `courses`

```bash
# Copier la migration de patch
cp xcsm-plugin/moodle-client-patches/database/migrations/add_xcsm_fields_to_courses.php \
   database/migrations/$(date +%Y_%m_%d_%H%M%S)_add_xcsm_fields_to_courses.php

php artisan migrate
```

### 1.6 Configurer la queue

```bash
# Creer la table de jobs
php artisan queue:table
php artisan migrate

# Lancer le worker en developpement
php artisan queue:work --queue=xcsm,default

# En production : utiliser Supervisor
# Voir xcsm-plugin/supervisor.conf
```

### 1.7 Configurer le logging

Ajouter dans `config/logging.php` :

```php
'channels' => [
    // ... channels existants ...
    'xcsm' => [
        'driver' => 'daily',
        'path'   => storage_path('logs/xcsm.log'),
        'level'  => env('XCSM_LOG_LEVEL', 'debug'),
        'days'   => 14,
    ],
],
```

### 1.8 Publier les assets CSS/JS

```bash
# Copier le Service Worker a la racine public/
cp xcsm-plugin/public/sw.js public/sw.js

# Copier le CSS
cp xcsm-plugin/public/xcsm-reader.css public/css/xcsm-reader.css
```

Puis ajouter dans votre layout `resources/views/layouts/app.blade.php` :

```html
<!-- Dans <head> -->
<link rel="stylesheet" href="{{ asset('css/xcsm-reader.css') }}">
<meta name="csrf-token" content="{{ csrf_token() }}">

<!-- Avant </body> -->
<script src="//unpkg.com/alpinejs@3.x.x/dist/cdn.min.js" defer></script>
<script>
    if ('serviceWorker' in navigator) {
        navigator.serviceWorker.register('/sw.js');
    }
</script>
```

### 1.9 Patcher le modele Course

Dans `app/Models/Course.php`, ajouter la relation et les methodes
documentees dans `moodle-client-patches/app/Models/Course.php`.

### 1.10 Patcher CourseController

Dans `app/Http/Controllers/CourseController.php`, ajouter les variables XCSM
a la methode `show()` (voir `moodle-client-patches/app/Http/Controllers/CourseController_patch.php`).

### 1.11 Integrer la vue du cours

Dans `resources/views/courses/show.blade.php`, ajouter :

```blade
@include('xcsm::xcsm.show_xcsm_partial')
```

---

## 2. Installation cote Django XCSM

### 2.1 Ajouter les variables d'environnement Django

Dans `.env` de Django XCSM :

```bash
# URL de base de Moodle-Client (pour l'envoi des webhooks)
XCSM_MOODLE_WEBHOOK_URL=http://localhost:8000

# Meme secret HMAC que celui de Moodle-Client
XCSM_WEBHOOK_SECRET=votre_secret_hmac_minimum_32_chars_ici
```

### 2.2 Copier les fichiers Python

```bash
# Copier les additions dans le projet Django
cp xcsm-plugin/xcsm-backend-additions/webhook_sender.py  xcsm/services/
cp xcsm-plugin/xcsm-backend-additions/webhook_signals.py xcsm/services/
cp xcsm-plugin/xcsm-backend-additions/serializers_addition.py xcsm/serializers_plugin.py
cp xcsm-plugin/xcsm-backend-additions/views_addition.py  xcsm/views_plugin.py
```

### 2.3 Connecter les signaux Django

Dans `xcsm/apps.py` :

```python
class XcsmConfig(AppConfig):
    name = 'xcsm'

    def ready(self):
        import xcsm.services.webhook_signals  # Connexion des signaux
```

### 2.4 Enregistrer la route de l'arbre complet

Dans `xcsm/urls.py`, ajouter :

```python
from .views_plugin import CoursArbreCompletView

urlpatterns = [
    # ... routes existantes ...
    path(
        'contenu/cours/<uuid:cours_id>/',
        CoursArbreCompletView.as_view(),
        name='cours-arbre-complet',
    ),
]
```

### 2.5 Installer les dependances Python

```bash
pip install requests
```

---

## 3. Verification de l'installation

### 3.1 Tester la connectivite API

```bash
# Depuis Moodle-Client
php artisan tinker
app(\Xcsm\EnricherPlugin\Services\SyncManager::class)->isOnline();
# Attendu : true
```

### 3.2 Tester un webhook manuellement

```bash
# Simuler un webhook publish depuis Django
curl -X POST http://localhost:8000/xcsm/webhook/publish \
  -H "Content-Type: application/json" \
  -H "X-XCSM-Signature: t=$(date +%s),v1=TEST" \
  -d '{"cours_id": "test-uuid", "event_type": "publish"}'
# Attendu : 401 (signature invalide = serveur repond)
```

### 3.3 Executer les tests PHPUnit

```bash
cd xcsm-plugin
./vendor/bin/phpunit
```

Attendu :

```text
Tests: 10, Assertions: 25, OK
```

### 3.4 Tester une synchronisation complete

```bash
php artisan tinker

# Declenchement manuel
\Xcsm\EnricherPlugin\Facades\XcsmEnricher::syncCours('uuid-du-cours-test', 1);

# Verification
\Xcsm\EnricherPlugin\Models\XcsmCours::first();
\Xcsm\EnricherPlugin\Models\XcsmGranule::count();
```

---

## 4. Configuration Supervisor (production)

Creer `/etc/supervisor/conf.d/xcsm-worker.conf` :

```ini
[program:xcsm-queue-worker]
process_name=%(program_name)s_%(process_num)02d
command=php /var/www/moodle-client/artisan queue:work database --queue=xcsm,default --sleep=3 --tries=3 --max-time=3600
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
user=www-data
numprocs=2
redirect_stderr=true
stdout_logfile=/var/log/xcsm-worker.log
stopwaitsecs=3600
```

```bash
supervisorctl reread
supervisorctl update
supervisorctl start xcsm-queue-worker:*
```

---

## 5. Commandes Artisan utiles

```bash
# Lister les cours synchronises
php artisan tinker -> \Xcsm\EnricherPlugin\Models\XcsmCours::all()

# Re-synchroniser tous les cours en erreur
php artisan tinker
\Xcsm\EnricherPlugin\Models\XcsmCours::where('statut', 'error')
    ->each(fn ($c) => \Xcsm\EnricherPlugin\Jobs\SyncCoursFromXcsmJob::dispatch($c->remote_id, $c->moodle_course_id));

# Vider le cache des vues Blade
php artisan view:clear

# Vider les jobs echoues XCSM
php artisan queue:flush
```

---

## 6. Troubleshooting

| Probleme                   | Cause probable                   | Solution                                            |
| -------------------------- | -------------------------------- | --------------------------------------------------- |
| `XcsmOfflineException`     | Django injoignable               | Verifier `XCSM_API_URL` et que Django est lance     |
| Webhook 401                | Secret HMAC different            | Verifier `XCSM_WEBHOOK_SECRET` dans les deux `.env` |
| Granules vides             | MongoDB non connecte cote Django | Verifier `MongoDBClient` dans Django                |
| FULLTEXT ne fonctionne pas | MySQL < 5.7 ou MyISAM            | Verifier `ENGINE=InnoDB` et version MySQL           |
| iFrame bloquee             | CSP headers                      | Ajouter `frame-ancestors 'self' XCSM_FRONTEND_URL`  |
| Job bloque en `syncing`    | Worker arrete                    | `php artisan queue:work --queue=xcsm`               |

---

## 7. Variables d'environnement completes

```dotenv
# Obligatoires
XCSM_API_URL=http://localhost:8000/api/v1
XCSM_API_TOKEN=
XCSM_WEBHOOK_SECRET=
XCSM_FRONTEND_URL=http://localhost:3000

# Optionnelles (valeurs par defaut)
XCSM_API_TIMEOUT=30
XCSM_ROUTE_PREFIX=xcsm
XCSM_LOG_CHANNEL=xcsm
XCSM_ADMIN_EMAIL=admin@example.com
XCSM_CACHE_TTL=3600
XCSM_READER_GRANULES_PER_PAGE=10
XCSM_DEBUG=false
```
