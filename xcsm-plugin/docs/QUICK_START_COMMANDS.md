# 🚀 Quick Start - Commandes Complètes pour Tester le Plugin

**Date:** 15 mai 2026  
**Version:** 3.0.0  
**Durée totale:** ~30 minutes pour tout tester

---

## 📦 PHASE 1 : Extraction & Installation (5 min)

### 1.1 Extraire l'archive
```bash
# Depuis /home/charlie-echo/Bureau/XCSM\ v3/
cd /home/charlie-echo/Bureau/XCSM\ v3/

# Vérifier que le tar.gz existe
ls -lh XCSM-Plugin-v3.0.0.tar.gz

# Extraire
tar -xzf XCSM-Plugin-v3.0.0.tar.gz

# Entrer dans le répertoire du plugin
cd XCSM-Plugin/xcsm-plugin

# Vérifier la structure
ls -la
```

**Résultat attendu :**
```
✅ composer.json
✅ phpunit.xml
✅ config/
✅ src/
✅ database/
✅ resources/
✅ tests/
✅ docs/
```

### 1.2 Installer les dépendances PHP
```bash
# Depuis /home/charlie-echo/Bureau/XCSM\ v3/XCSM-Plugin/xcsm-plugin/

# Nettoyer (en cas de réinstall)
rm -rf vendor/ composer.lock

# Installer avec Composer
composer install

# Vérifier installation
composer show | grep -E "firebase|htmlpurifier|guzzlehttp"
```

**Résultat attendu :**
```
firebase/php-jwt                    6.0.0     PHP library for JWT
guzzlehttp/guzzle                   7.7.0     HTTP client
voku/htmlpurifier-laravel          ~2.0      HTML Purifier Laravel
```

---

## 🔧 PHASE 2 : Configuration Moodle-client (5 min)

### 2.1 Aller dans le projet Moodle-client
```bash
# Depuis /home/charlie-echo/Bureau/XCSM\ v3/XCSM-Plugin/xcsm-plugin/
cd ../../Moodle-client

# Vérifier le projet Laravel
php artisan --version

# Vérifier que les prérequis sont OK
php artisan tinker
# Dans tinker :
# >>> phpversion()  => "8.1.x"
# >>> exit
```

### 2.2 Enregistrer le plugin dans Moodle-client
```bash
# Ajouter le plugin localement via composer.json
# Ouvrir : Moodle-client/composer.json

# Ajouter dans "repositories" (après "type": "composer")
"repositories": [
    {
        "type": "path",
        "url": "../XCSM-Plugin/xcsm-plugin",
        "options": {
            "symlink": true
        }
    }
]

# Ajouter dans "require"
"require": {
    "xcsm/enricher-plugin": "^1.0"
}
```

### 2.3 Installer le plugin dans Moodle-client
```bash
# Depuis Moodle-client/
composer update

# Vérifier installation
ls -la vendor/xcsm/

# Publier les assets
php artisan vendor:publish --provider="Xcsm\EnricherPlugin\XcsmPluginServiceProvider"

# Vérifier
ls -la config/xcsm.php
ls -la database/migrations/ | grep xcsm
```

**Résultat attendu :**
```
✅ config/xcsm.php créé
✅ Migrations XCSM présentent
✅ vendor/xcsm/enricher-plugin/ accesible
```

### 2.4 Configurer les variables d'environnement
```bash
# Éditer Moodle-client/.env
cat >> .env << 'EOF'

# XCSM Plugin Configuration
XCSM_JWT_SECRET=your-secret-key-min-32-characters-here!
XCSM_IFRAME_LOAD_SLO_MS=2000
XCSM_SEARCH_SLO_MS=100
XCSM_OFFLINE_FIRST_ENABLED=true
XCSM_OFFLINE_CACHE_TTL_HOURS=24
XCSM_PERFORMANCE_MONITORING_ENABLED=true

# Frontend (Development)
XCSM_IFRAME_URL=http://localhost:3000/studio
XCSM_ALLOWED_CORS_ORIGINS=http://localhost:3000,http://127.0.0.1:3000

# Backend (Development)
XCSM_API_URL=http://localhost:8000
XCSM_WEBHOOK_SECRET=webhook-secret-for-django-validation

# Mode
XCSM_ENV=development
EOF

# Vérifier
grep "XCSM_" .env | head -10
```

### 2.5 Créer les tables
```bash
# Depuis Moodle-client/
php artisan migrate --path=vendor/xcsm/enricher-plugin/database/migrations

# Vérifier
php artisan tinker
# >>> \Illuminate\Support\Facades\DB::table('xcsm_documents')->get()
# >>> exit
```

---

## 🎬 PHASE 3 : Lancer l'Environnement Complet (5 min)

### 3.1 Terminal 1 - Moodle-client (Laravel)
```bash
# Terminal 1 - Moodle-client
cd /home/charlie-echo/Bureau/XCSM\ v3/Moodle-client

# Démarrer le serveur Laravel
php artisan serve --host=127.0.0.1 --port=8080

# ✅ Résultat attendu : Server running at http://127.0.0.1:8080
```

### 3.2 Terminal 2 - Backend Django (optionnel mais recommandé)
```bash
# Terminal 2 - Backend Django
cd /home/charlie-echo/Bureau/XCSM\ v3/XCSM-V2-back

# Vérifier Python
python --version  # Python 3.11+

# Installer dépendances
pip install -r requirements.txt

# Migrations
python manage.py migrate

# Démarrer serveur
python manage.py runserver 0.0.0.0:8000

# ✅ Résultat attendu : Starting development server at http://127.0.0.1:8000
```

### 3.3 Terminal 3 - Frontend Next.js
```bash
# Terminal 3 - Frontend
cd /home/charlie-echo/Bureau/XCSM\ v3/XCSM-V2-front

# Installer dépendances
npm install
# ou
yarn install

# Démarrer
npm run dev

# ✅ Résultat attendu : ▲ Next.js 15.2.8 ... ready on http://localhost:3000
```

### 3.4 Terminal 4 - Redis (recommandé pour cache/queue)
```bash
# Terminal 4 - Redis (optionnel)
redis-server --port 6379

# ✅ Résultat attendu : Ready to accept connections
```

**État final :**
```
Terminal 1 (Moodle-client)  : http://127.0.0.1:8080  ✅
Terminal 2 (Django)         : http://127.0.0.1:8000  ✅
Terminal 3 (Next.js)        : http://localhost:3000  ✅
Terminal 4 (Redis)          : localhost:6379         ✅
```

---

## 🧪 PHASE 4 : Tester les Fonctionnalités (10 min)

### 4.1 Accéder au plugin via l'iFrame
```bash
# Ouvrir navigateur
# URL : http://127.0.0.1:8080/xcsm-studio/1

# Vérifier dans la console browser (F12)
# Vous devez voir :
# ✅ iFrame chargée en <2 secondes
# ✅ Console sans erreurs CORS
# ✅ PostMessage reçus
# ✅ JWT token valide
```

### 4.2 Tester la génération du JWT
```bash
# Terminal Artisan - Moodle-client
cd /home/charlie-echo/Bureau/XCSM\ v3/Moodle-client

php artisan tinker

# Générer un JWT pour test
>>> $service = app('Xcsm\EnricherPlugin\Services\XcsmIFrameService');
>>> $jwt = $service->generateJWT(['moodle_course_id' => 1, 'user_id' => 123]);
>>> echo $jwt;

# ✅ Résultat : eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9...

# Vérifier le contenu du JWT
>>> $decoded = $service->validateJWT($jwt);
>>> echo json_encode($decoded, JSON_PRETTY_PRINT);

# Vérifier l'expiration
>>> echo "Expire dans " . ($decoded->exp - time()) . " secondes";

# ✅ Résultat attendu : 900 secondes (15 minutes)

# Tester JWT expiré
>>> $service->validateJWT('invalid.jwt.here');

# ✅ Résultat attendu : Exception levée

>>> exit
```

### 4.3 Tester l'iFrame et PostMessage
```bash
# Depuis le navigateur (http://127.0.0.1:8080/xcsm-studio/1)
# Ouvrir Console (F12)

# Test 1 : Vérifier les headers CSP
console.log(document.head.querySelector('meta[http-equiv="Content-Security-Policy"]')?.content);

# ✅ Résultat : frame-src 'self' http://localhost:3000

# Test 2 : Vérifier PostMessage reçu
window.addEventListener('message', (event) => {
  console.log('📨 Message reçu :', event.data);
});

# Test 3 : Envoyer un message à l'iFrame
document.querySelector('iframe').contentWindow.postMessage(
  { 
    action: 'LOAD_COURSE', 
    courseId: 1,
    timestamp: Date.now()
  },
  'http://localhost:3000'
);

# ✅ Vous verrez dans la console iFrame : 📨 LOAD_COURSE reçu

# Test 4 : Vérifier les headers de sécurité
fetch('http://127.0.0.1:8080/xcsm-studio/1')
  .then(r => {
    console.log('X-Frame-Options:', r.headers.get('X-Frame-Options'));
    console.log('X-Content-Type-Options:', r.headers.get('X-Content-Type-Options'));
    console.log('X-XSS-Protection:', r.headers.get('X-XSS-Protection'));
  });
```

### 4.4 Tester la recherche (ENF-05 : <100ms)
```bash
# Terminal Artisan - Moodle-client
cd /home/charlie-echo/Bureau/XCSM\ v3/Moodle-client

php artisan tinker

# Insérer des documents de test
>>> $documents = [];
>>> for ($i = 1; $i <= 100; $i++) {
>>>   $documents[] = [
>>>     'course_id' => 1,
>>>     'content' => 'Test document ' . $i . ' avec contenu de recherche',
>>>     'created_at' => now(),
>>>     'updated_at' => now()
>>>   ];
>>> }
>>> \Illuminate\Support\Facades\DB::table('xcsm_documents')->insert($documents);

# ✅ 100 documents créés

# Tester la recherche
>>> $startTime = microtime(true);
>>> $results = \Illuminate\Support\Facades\DB::table('xcsm_documents')
>>>   ->whereRaw("MATCH(content) AGAINST(? IN BOOLEAN MODE)", ['test'])
>>>   ->get();
>>> $duration = (microtime(true) - $startTime) * 1000;
>>> echo "Recherche : " . $duration . "ms (Limite: 100ms)";

# ✅ Résultat attendu : 15-45ms (bien sous 100ms)

>>> exit
```

### 4.5 Tester la Performance de Chargement (ENF-01 : <2s)
```bash
# Depuis le navigateur
# Ouvrir DevTools (F12) -> Onglet Network

# Charger l'iFrame
# Observation :
# ✅ Temps total de chargement : <2 secondes
# ✅ Requests JavaScript : compressées
# ✅ Images : lazy-loadées
# ✅ CSS : minifié

# Vérifier le timing dans Performance tab
# 1. Ouvrir Performance tab
# 2. Cliquer Record
# 3. Rafraîchir la page
# 4. Arrêter recording
# 5. Consulter le timing

# ✅ Résultat attendu :
#    - First Paint : <500ms
#    - First Contentful Paint : <800ms
#    - Largest Contentful Paint : <1.5s
```

### 4.6 Tester les Headers de Sécurité (ENF-04 : CSP, CORS)
```bash
# Terminal - Vérifier les headers CSP
curl -i http://127.0.0.1:8080/xcsm-studio/1 | grep -i "content-security-policy"

# ✅ Résultat attendu :
# Content-Security-Policy: default-src 'self'; frame-src 'self' http://localhost:3000; script-src 'self' 'unsafe-inline';

# Vérifier X-Frame-Options
curl -i http://127.0.0.1:8080/xcsm-studio/1 | grep -i "x-frame-options"

# ✅ Résultat attendu :
# X-Frame-Options: SAMEORIGIN

# Vérifier CORS
curl -i -H "Origin: http://localhost:3000" http://127.0.0.1:8080/xcsm-studio/1 | grep -i "access-control"

# ✅ Résultat attendu :
# Access-Control-Allow-Origin: http://localhost:3000
```

### 4.7 Tester le Mode Offline (ENF-07 : IndexedDB)
```bash
# Dans le navigateur (F12 -> Application -> Storage -> IndexedDB)

# Test 1 : Vérifier l'initialisation du cache offline
>>> const service = window.xcsmOfflineService;
>>> console.log(service.initialized);
# ✅ Résultat : true

# Test 2 : Stocker des données offline
>>> await service.cacheDocument({
>>>   id: 1,
>>>   title: 'Test Document',
>>>   content: 'Content for offline testing'
>>> });

# Test 3 : Récupérer depuis le cache
>>> const doc = await service.getDocumentFromCache(1);
>>> console.log(doc);
# ✅ Résultat : Document récupéré depuis IndexedDB (même si serveur offline)

# Test 4 : Vérifier la TTL (24 heures)
>>> const metadata = await service.getCacheMetadata();
>>> console.log(metadata.expiration);
# ✅ Résultat : Date d'expiration correcte (now + 24h)
```

### 4.8 Tester le Webhook (ENF-06 : HMAC Validation)
```bash
# Terminal - Simuler un appel webhook depuis Django
curl -X POST http://127.0.0.1:8080/xcsm/webhook \
  -H "Content-Type: application/json" \
  -H "X-XCSM-Signature: sha256=HMAC_VALUE_HERE" \
  -d '{
    "event": "document.processed",
    "courseId": 1,
    "documentId": 123,
    "timestamp": '$(date +%s)'
  }'

# ✅ Résultat attendu : 200 OK avec réponse
# {
#   "status": "success",
#   "message": "Webhook processed",
#   "id": "webhook_123"
# }

# Test avec signature invalide (doit rejeter)
curl -X POST http://127.0.0.1:8080/xcsm/webhook \
  -H "Content-Type: application/json" \
  -H "X-XCSM-Signature: sha256=INVALID_SIGNATURE" \
  -d '{
    "event": "document.processed",
    "courseId": 1,
    "documentId": 123,
    "timestamp": '$(date +%s)'
  }'

# ✅ Résultat attendu : 401 Unauthorized
```

---

## 🧬 PHASE 5 : Exécuter les Tests (5 min)

### 5.1 Tests Unitaires
```bash
# Depuis XCSM-Plugin/xcsm-plugin/
cd /home/charlie-echo/Bureau/XCSM\ v3/XCSM-Plugin/xcsm-plugin

# Exécuter tous les tests
./vendor/bin/phpunit

# ✅ Résultat attendu :
# OK (62 tests, 95% coverage)

# Exécuter un test spécifique
./vendor/bin/phpunit tests/Feature/IFrameConformityTest.php

# ✅ Résultat attendu :
# OK (12 tests)

# Exécuter avec couverture de code
./vendor/bin/phpunit --coverage-html=coverage

# Ouvrir le rapport
open coverage/index.html  # Mac
# ou
firefox coverage/index.html  # Linux
```

### 5.2 Tests d'Intégration
```bash
# Depuis XCSM-Plugin/xcsm-plugin/

# Exécuter tests d'intégration uniquement
./vendor/bin/phpunit --filter Integration

# Tester le webhook
./vendor/bin/phpunit tests/Feature/WebhookIntegrationTest.php

# Tester l'iFrame
./vendor/bin/phpunit tests/Feature/IFrameConformityTest.php

# ✅ Résultat attendu : All tests pass
```

### 5.3 Tests de Conformité
```bash
# Tests de conformité iFrame (8 EF + 10 ENF)
./vendor/bin/phpunit tests/Feature/IFrameConformityTest.php -v

# Résultat détaillé pour chaque requirement
# ✅ EF-01 (iFrame isolation)
# ✅ EF-02 (PostMessage)
# ✅ EF-03 (Course edit)
# ✅ EF-04 (Offline progress)
# ✅ EF-05 (Search <100ms)
# ✅ EF-06 (Webhook HMAC)
# ✅ EF-07 (Offline access)
# ✅ EF-08 (Real-time sync)
# ✅ ENF-01 (Load <2s)
# ✅ ENF-04 (CSP headers)
# ✅ ENF-05 (CORS)
# ✅ ENF-07 (JWT 15min)
# ... et plus
```

---

## 📊 PHASE 6 : Monitoring & Observabilité (3 min)

### 6.1 Vérifier les Logs
```bash
# Logs d'application
tail -f /home/charlie-echo/Bureau/XCSM\ v3/Moodle-client/storage/logs/laravel.log

# Vérifier les erreurs de plugin
tail -f /home/charlie-echo/Bureau/XCSM\ v3/Moodle-client/storage/logs/laravel.log | grep "XCSM"

# ✅ Résultat attendu : Pas d'erreurs CRITICAL
```

### 6.2 Vérifier les Performances
```bash
# Terminal Artisan
cd /home/charlie-echo/Bureau/XCSM\ v3/Moodle-client

php artisan tinker

# Récupérer les métriques de performance enregistrées
>>> $metrics = \Illuminate\Support\Facades\Cache::get('xcsm:performance_metrics:1');
>>> echo json_encode($metrics, JSON_PRETTY_PRINT);

# ✅ Résultat attendu :
# {
#   "iframe_load_ms": 1250,
#   "search_query_ms": 45,
#   "webhook_process_ms": 230,
#   "last_updated": "2026-05-15T14:30:45Z"
# }

>>> exit
```

### 6.3 Dashboard SonarQube (optionnel)
```bash
# Lancer SonarQube (si docker-compose disponible)
cd /home/charlie-echo/Bureau/XCSM\ v3/XCSM-Plugin/xcsm-plugin

docker-compose -f docker-compose.sonarqube.yml up -d

# Accéder au dashboard
# http://localhost:9000
# Login: admin / admin (par défaut)

# Analyser le code
./vendor/bin/sonar-scanner \
  -Dsonar.projectKey=xcsm-plugin \
  -Dsonar.sources=src,tests \
  -Dsonar.host.url=http://localhost:9000

# ✅ Résultat : Voir le rapport qualité
```

---

## 🔍 PHASE 7 : Manipulations Avancées (5 min)

### 7.1 Créer un Cours de Test Complet
```bash
# Terminal Artisan - Moodle-client
cd /home/charlie-echo/Bureau/XCSM\ v3/Moodle-client

php artisan tinker

# Créer un utilisateur (enseignant)
>>> $teacher = \App\Models\User::create([
>>>   'name' => 'John Teacher',
>>>   'email' => 'teacher@example.com',
>>>   'password' => bcrypt('password'),
>>>   'role' => 'teacher'
>>> ]);

# Créer un cours
>>> $course = \App\Models\Course::create([
>>>   'name' => 'Test Course for XCSM',
>>>   'description' => 'Full testing course',
>>>   'user_id' => $teacher->id,
>>>   'status' => 'active'
>>> ]);

# Associer au plugin
>>> $xcsmCourse = \App\Models\XcsmCourse::create([
>>>   'moodle_course_id' => $course->id,
>>>   'xcsm_course_id' => 'test-course-001',
>>>   'status' => 'active'
>>> ]);

echo "Cours créé : ID Moodle = " . $course->id;

>>> exit
```

### 7.2 Uploader des Documents de Test
```bash
# Terminal Artisan
php artisan tinker

# Créer des documents
>>> $documents = [
>>>   [
>>>     'course_id' => 1,
>>>     'title' => 'Document 1 - Math',
>>>     'content' => 'Content about mathematics',
>>>     'type' => 'pdf',
>>>     'file_path' => 'storage/documents/doc1.pdf',
>>>     'status' => 'processed'
>>>   ],
>>>   [
>>>     'course_id' => 1,
>>>     'title' => 'Document 2 - Science',
>>>     'content' => 'Content about science and physics',
>>>     'type' => 'pdf',
>>>     'file_path' => 'storage/documents/doc2.pdf',
>>>     'status' => 'processed'
>>>   ]
>>> ];

>>> foreach ($documents as $doc) {
>>>   \App\Models\XcsmDocument::create($doc);
>>> }

# Vérifier
>>> \App\Models\XcsmDocument::where('course_id', 1)->count();
# ✅ Résultat : 2

>>> exit
```

### 7.3 Déclencher le Traitement Webhook
```bash
# Terminal - Envoyer un webhook test
WEBHOOK_SECRET="webhook-secret-for-django-validation"
TIMESTAMP=$(date +%s)
PAYLOAD='{"event":"document.processed","courseId":1,"documentId":123,"timestamp":'$TIMESTAMP'}'
SIGNATURE=$(echo -n "$PAYLOAD" | openssl dgst -sha256 -hmac "$WEBHOOK_SECRET" | sed 's/^.*= //')

curl -X POST http://127.0.0.1:8080/xcsm/webhook \
  -H "Content-Type: application/json" \
  -H "X-XCSM-Signature: sha256=$SIGNATURE" \
  -d "$PAYLOAD" \
  -v

# ✅ Résultat : 200 OK
```

### 7.4 Tester la Synchronisation Offline
```bash
# Depuis le navigateur (F12 Console)

# 1. Charger des données en ligne
>>> fetch('http://127.0.0.1:8080/xcsm/api/documents/1')
>>>   .then(r => r.json())
>>>   .then(data => console.log('Données :', data));

# 2. Simuler la perte de connexion (DevTools -> Network -> Offline)

# 3. Vérifier que les données sont encore accessibles
>>> fetch('http://127.0.0.1:8080/xcsm/api/documents/1')
>>>   .then(r => r.json())
>>>   .then(data => console.log('Données offline :', data));
# ✅ Résultat : Les données viennent du cache IndexedDB

# 4. Revenir en ligne et synchroniser
# (Les données modifiées offline seront synchro)
```

### 7.5 Vérifier la Base de Données
```bash
# Terminal - Accéder à MySQL
mysql -u root -p moodle_client

# Vérifier les tables du plugin
> SHOW TABLES LIKE 'xcsm_%';

# ✅ Résultat :
# xcsm_courses
# xcsm_documents
# xcsm_performance_metrics
# xcsm_webhook_logs
# xcsm_offline_cache

# Vérifier les documents
> SELECT id, title, status FROM xcsm_documents LIMIT 5;

# Vérifier les logs webhook
> SELECT event, status, created_at FROM xcsm_webhook_logs ORDER BY created_at DESC LIMIT 10;

# Quitter
> exit
```

---

## 📋 Checklist de Vérification Complète

Cochez chaque point au fur et à mesure :

```
INSTALLATION
☐ TAR.GZ extrait
☐ Dépendances PHP installées (composer install)
☐ Plugin enregistré dans Moodle-client
☐ Variables d'environnement configurées
☐ Migrations exécutées
☐ Assets publiés

LANCEMENT
☐ Moodle-client tourne (port 8080)
☐ Django tourne (port 8000) - optionnel
☐ Next.js tourne (port 3000)
☐ Redis tourne (port 6379) - optionnel
☐ Aucune erreur dans les logs

FONCTIONNALITÉS
☐ iFrame charge en <2s (ENF-01)
☐ JWT généré et validé (ENF-07)
☐ PostMessage reçus (EF-02)
☐ Headers CSP corrects (ENF-04)
☐ Recherche <100ms (ENF-05)
☐ Mode offline fonctionne (EF-07)
☐ Webhooks HMAC validés (EF-06)
☐ Cookies et cache OK

TESTS
☐ 62+ tests passent
☐ Coverage ≥95%
☐ 0 erreurs CRITICAL
☐ Conformité iFrame 100% (8 EF + 10 ENF)

DATABASE
☐ Tables xcsm_* créées
☐ Documents créés avec succès
☐ Webhook logs enregistrés
☐ Performance metrics OK

SÉCURITÉ
☐ JWT validation fonctionne
☐ HMAC signatures validées
☐ XSS sanitization OK
☐ CORS headers correct
☐ CSP headers appliquées

PERFORMANCE
☐ iFrame load <2s ✅
☐ Search queries <100ms ✅
☐ Offline cache working ✅
☐ Redis cache OK (si activé) ✅
```

---

## 🆘 Troubleshooting Rapide

### Erreur : "Command not found: composer"
```bash
# Installer Composer
curl -sS https://getcomposer.org/installer | php
sudo mv composer.phar /usr/local/bin/composer
```

### Erreur : "Port 8080 déjà utilisé"
```bash
# Trouver le process qui utilise le port
lsof -i :8080

# Utiliser un autre port
php artisan serve --port=8081
```

### Erreur : "SQLSTATE[HY000]: General error: 15 Readonly database"
```bash
# Vérifier les permissions
chmod 755 storage
chmod -R 777 storage/logs
chmod -R 777 storage/framework
```

### Erreur : "JWT token invalid"
```bash
# Vérifier la secret key
grep XCSM_JWT_SECRET .env

# Vérifier qu'il a au moins 32 caractères
# Si non, régénérer
php artisan key:generate  # Génère APP_KEY
# Puis définir manuellement XCSM_JWT_SECRET
```

### Erreur : "iframe blocked by CSP"
```bash
# Vérifier la configuration xcsm.php
cat config/xcsm.php | grep -A5 "csp_header"

# S'assurer que localhost:3000 est dans allowed_cors_origins
```

---

## 📚 Fichiers Documentation Référencés

Pour chaque phase, consultez :

1. **Installation** → `docs/INSTALLATION_GUIDE.md`
2. **Configuration** → `docs/IMPLEMENTATION_GUIDE.md`
3. **Tests complets** → `docs/TESTING_GUIDE.md`
4. **Déploiement** → `docs/DEPLOYMENT_GUIDE.md`
5. **Fonctionnalités** → `docs/USER_GUIDE.md`
6. **Conformité** → `docs/XCSM_IFRAME_CONFORMITE.md`
7. **Navigation** → `docs/INDEX.md`

---

## 🎯 Commandes Rapides (Copy-Paste)

### Setup complet (one-liner)
```bash
cd XCSM-Plugin/xcsm-plugin && \
composer install && \
cd ../../Moodle-client && \
php artisan migrate && \
php artisan vendor:publish --provider="Xcsm\EnricherPlugin\XcsmPluginServiceProvider" && \
echo "✅ Setup complet!"
```

### Lancer tout (4 terminals)
```bash
# Terminal 1
cd Moodle-client && php artisan serve --port=8080

# Terminal 2
cd XCSM-V2-back && python manage.py runserver 0.0.0.0:8000

# Terminal 3
cd XCSM-V2-front && npm run dev

# Terminal 4
redis-server --port 6379
```

### Exécuter tous les tests
```bash
cd XCSM-Plugin/xcsm-plugin && ./vendor/bin/phpunit
```

### Accéder à l'iFrame
```bash
# Navigateur
http://127.0.0.1:8080/xcsm-studio/1
```

---

**Version:** 3.0.0  
**Mise à jour:** 15 mai 2026  
**Status:** ✅ Production-ready
