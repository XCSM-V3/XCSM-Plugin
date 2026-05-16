# Fonctionnalités du Plugin XCSM pour Moodle-Client

**Package** : `xcsm/enricher-plugin` v1.0.0  
**Équipe** : 4G-I2027 ENSPY  
**Stack** : Laravel (plugin) ↔ Django XCSM (backend) ↔ Next.js (frontend)

---

## Vue d'ensemble

Le plugin `xcsm/enricher-plugin` est un package Laravel qui s'installe dans l'application **Moodle-Client** et lui apporte un ensemble de fonctionnalités pédagogiques avancées issues de la plateforme **XCSM** (eXtended Content & Skills Manager). Il agit comme un pont bidirectionnel entre les deux systèmes, en synchronisant les contenus de cours, en exposant des interfaces utilisateur enrichies et en garantissant la disponibilité des contenus même sans connexion réseau.

---

## 1. Synchronisation automatique des cours (Webhooks HMAC-SHA256)

### Ce que ça fait
Dès qu'un enseignant publie ou modifie un cours dans XCSM (Django), Moodle-Client est notifié automatiquement et met à jour son cache local sans aucune intervention manuelle.

### Comment ça marche
- Le backend Django XCSM envoie une requête HTTP POST vers Moodle-Client sur les endpoints `/xcsm/webhook/publish`, `/xcsm/webhook/update` ou `/xcsm/webhook/delete`.
- Chaque requête est signée avec un secret HMAC-SHA256 partagé. Le header `X-XCSM-Signature` contient le timestamp et la signature (`t={ts},v1={hex_sig}`).
- Le plugin vérifie la signature côté Laravel (`WebhookVerifier`) avec une tolérance anti-replay de 5 minutes pour bloquer les attaques par rejeu.
- Si la signature est valide, un job asynchrone (`SyncCoursFromXcsmJob`) est dispatché sur la queue `xcsm` et retourne immédiatement `202 Accepted` à Django (architecture fire-and-forget).

### Événements gérés
| Événement | Endpoint | Effet |
|-----------|----------|-------|
| Publication d'un cours | `POST /xcsm/webhook/publish` | Synchronisation complète du cours |
| Mise à jour d'un cours | `POST /xcsm/webhook/update` | Re-synchronisation complète |
| Suppression d'un cours | `POST /xcsm/webhook/delete` | Suppression du cache local |

### Fichiers concernés
- `src/Http/Controllers/WebhookController.php`
- `src/Services/WebhookVerifier.php`
- `src/Http/Middleware/VerifyXcsmWebhookSignature.php`
- `xcsm-backend-additions/webhook_sender.py` (côté Django)
- `xcsm-backend-additions/webhook_signals.py` (signaux Django post_save/post_delete)

---

## 2. Synchronisation asynchrone résiliente (Queue Jobs)

### Ce que ça fait
La synchronisation d'un cours (récupération de l'arbre complet depuis l'API Django, purification HTML, insertion en base MySQL) est exécutée en arrière-plan de façon résiliente, sans bloquer les utilisateurs.

### Comment ça marche
- Le job `SyncCoursFromXcsmJob` est dispatché sur la queue dédiée `xcsm`.
- Il appelle `SyncManager::syncCours()` qui récupère l'arbre complet du cours via `GET /api/v1/contenu/cours/{uuid}/`.
- La synchronisation est une transaction ACID atomique : suppression de l'ancienne hiérarchie puis re-insertion complète. En cas d'erreur, tout est rollbacké.
- Le job implémente `ShouldBeUnique` : deux synchronisations du même cours ne peuvent pas coexister dans la queue.
- En cas d'échec, le backoff exponentiel retente automatiquement : 1 min, 5 min, 15 min, 1 h, 4 h (5 tentatives max, pendant 24 h au total).
- En cas d'échec définitif, le cours est marqué `error` en base et l'administrateur est alerté.

### Hiérarchie pédagogique synchronisée
```
Cours → Parties → Chapitres → Sections → Sous-Sections → Granules
```
Chaque niveau est stocké dans une table MySQL dédiée (`xcsm_cours`, `xcsm_parties`, `xcsm_chapitres`, `xcsm_sections`, `xcsm_sous_sections`, `xcsm_granules`).

### Fichiers concernés
- `src/Jobs/SyncCoursFromXcsmJob.php`
- `src/Services/SyncManager.php`
- `src/Services/ApiClient.php`
- `database/migrations/2024_01_01_000001_create_xcsm_cours_table.php` à `..._000007_create_xcsm_granules_table.php`

---

## 3. Purification HTML anti-XSS du contenu pédagogique

### Ce que ça fait
Tout le contenu HTML des granules pédagogiques (textes, tableaux, images, vidéos intégrées) est systématiquement nettoyé avant d'être stocké en base, éliminant tout risque d'injection XSS.

### Comment ça marche
- La bibliothèque `ezyang/htmlpurifier` est utilisée avec une configuration stricte.
- Seules les balises pédagogiques légitimes sont autorisées : `p`, `h1`–`h6`, `ul/ol/li`, `table`, `a`, `img`, `blockquote`, `pre`, `code`, `figure`, `iframe` (YouTube/Vimeo uniquement).
- Les événements JavaScript (`onclick`, `onerror`, etc.) sont supprimés.
- Les URI schemes autorisés sont limités à `http`, `https`, `mailto`.
- Les iFrames sont restreintes aux domaines YouTube et Vimeo via une expression régulière.
- Un texte brut (`contenu_texte_brut`) est dérivé par `strip_tags()` pour alimenter l'index FULLTEXT.

### Fichiers concernés
- `src/Services/SyncManager.php` (méthode `purifyHtml()`)
- `database/migrations/2024_01_01_000007_create_xcsm_granules_table.php`

---

## 4. Lecteur de cours Offline-First pour les étudiants

### Ce que ça fait
Les étudiants peuvent consulter l'intégralité du contenu d'un cours XCSM directement depuis Moodle-Client, même sans connexion internet, grâce à un cache local MySQL et un Service Worker.

### Comment ça marche
- Le contenu HTML de tous les granules est stocké localement dans la table `xcsm_granules` lors de la synchronisation.
- La page du lecteur (`/xcsm/reader/cours/{id}`) charge la hiérarchie complète du cours depuis MySQL (eager loading pour éviter le problème N+1).
- La navigation entre granules se fait en AJAX (Alpine.js) via `GET /xcsm/reader/cours/{id}/granule/{granuleId}` sans rechargement de page.
- Un Service Worker (`public/sw.js`) met en cache les pages Blade rendues pour une disponibilité hors ligne.
- Le premier granule du cours est affiché par défaut à l'ouverture.

### Fichiers concernés
- `src/Http/Controllers/XcsmReaderController.php`
- `public/sw.js`
- `public/xcsm-reader.css`
- `resources/views/xcsm/reader.blade.php`

---

## 5. Recherche FULLTEXT offline dans les contenus

### Ce que ça fait
Les étudiants et enseignants peuvent effectuer des recherches instantanées dans le contenu de tous les cours synchronisés, sans aucun appel réseau vers XCSM.

### Comment ça marche
- La table `xcsm_granules` possède un index FULLTEXT MySQL sur les colonnes `titre` et `contenu_texte_brut`.
- La recherche utilise le mode BOOLEAN de MySQL (`MATCH ... AGAINST ... IN BOOLEAN MODE`) pour des résultats pertinents et rapides.
- Les résultats sont triés par score de pertinence décroissant, limités à 50 résultats.
- La recherche est accessible via une page Blade (`GET /xcsm/recherche`) et un endpoint JSON pour l'AJAX (`GET /xcsm/api/recherche`).
- Un filtre par cours est disponible pour restreindre la recherche à un cours spécifique.
- La query est nettoyée avant exécution pour éviter les injections dans la syntaxe FULLTEXT.
- Performance cible : < 100 ms pour 50 000 granules.

### Fichiers concernés
- `src/Http/Controllers/XcsmSearchController.php`
- `database/migrations/2024_01_01_000007_create_xcsm_granules_table.php` (index FULLTEXT)

---

## 6. Suivi de progression des étudiants (Offline-First)

### Ce que ça fait
Le plugin enregistre automatiquement quels granules chaque étudiant a consultés, calcule un pourcentage de progression par cours, et fonctionne même hors ligne grâce à une synchronisation différée.

### Comment ça marche
- Chaque consultation d'un granule déclenche un appel `POST /xcsm/progression` (fire-and-forget).
- La table `xcsm_progressions` stocke `(user_id, granule_id, nb_consultations, date_consultation)` avec une contrainte d'unicité pour l'idempotence.
- Si l'étudiant est hors ligne, l'appel échoue silencieusement et `localStorage` conserve l'état local. À la reconnexion, Alpine.js envoie les consultations manquantes en lot.
- L'endpoint `GET /xcsm/progression/{cours_id}` retourne le pourcentage de progression, le nombre de granules consultés et la liste des IDs consultés.
- La progression est pré-chargée dans la vue du lecteur pour initialiser Alpine.js sans appel supplémentaire.

### Fichiers concernés
- `src/Http/Controllers/XcsmProgressionController.php`
- `database/migrations/2024_01_01_000008_create_xcsm_progressions_table.php`

---

## 7. Studio enseignant — Intégration iFrame sécurisée

### Ce que ça fait
Les enseignants accèdent à l'éditeur de cours XCSM (frontend Next.js) directement depuis Moodle-Client, dans une iFrame sécurisée, sans quitter l'interface Moodle.

### Comment ça marche
- La route `GET /xcsm-studio/{moodleCourseId}` affiche une page Blade contenant l'iFrame pointant vers le frontend Next.js XCSM.
- L'URL de l'iFrame est générée dynamiquement avec un token JWT court-terme (15 min, algorithme HS256) contenant l'ID du cours Moodle et le scope `iframe:studio`.
- Le mode est automatiquement détecté via les paramètres `mode=create|edit` de la route frontend unique `/studio`.
- La communication bidirectionnelle entre l'iFrame et Moodle-Client utilise le protocole `postMessage` standardisé XCSM.
- Quand l'enseignant publie depuis l'iFrame, le message `XCSM_PUBLISH_SUCCESS` déclenche automatiquement une synchronisation côté Moodle-Client.
- Un badge de statut en temps réel affiche l'état de la synchronisation (Chargement / Prêt / Synchronisation / Synchronisé / Erreur).

### Protocole postMessage XCSM
| Action | Direction | Signification |
|--------|-----------|---------------|
| `XCSM_READY` | iFrame → Moodle | L'éditeur est chargé et prêt |
| `XCSM_PUBLISH_SUCCESS` | iFrame → Moodle | Publication réussie, déclenche la sync |
| `XCSM_SAVE_DRAFT` | iFrame → Moodle | Brouillon sauvegardé |
| `XCSM_SYNC_START` | iFrame → Moodle | Synchronisation démarrée |
| `XCSM_SYNC_COMPLETE` | iFrame → Moodle | Synchronisation terminée |
| `XCSM_ERROR` | iFrame → Moodle | Erreur dans l'éditeur |

### Fichiers concernés
- `src/Http/Controllers/XcsmStudioController.php`
- `src/Services/XcsmIFrameService.php`
- `resources/views/xcsm/studio.blade.php`

---

## 8. Sécurité de l'iFrame (CSP, CORS, JWT, Headers)

### Ce que ça fait
Toutes les pages du plugin exposant l'iFrame XCSM sont protégées par un ensemble d'en-têtes de sécurité HTTP stricts, empêchant le clickjacking, les injections de contenu et les accès non autorisés.

### En-têtes appliqués automatiquement
| En-tête | Valeur | Protection |
|---------|--------|------------|
| `Content-Security-Policy` | `frame-src {XCSM_URL}; default-src 'self'; ...` | Restreint les sources de contenu |
| `X-Frame-Options` | `SAMEORIGIN` | Empêche le clickjacking |
| `X-Content-Type-Options` | `nosniff` | Empêche le MIME-sniffing |
| `X-XSS-Protection` | `1; mode=block` | Filtre XSS navigateur |
| `Referrer-Policy` | `no-referrer` | Protection de la vie privée |
| `Strict-Transport-Security` | `max-age=31536000; includeSubDomains` | Force HTTPS |

### Validation des messages postMessage
- L'origine de chaque message est vérifiée contre la liste blanche `XCSM_ALLOWED_POSTMESSAGE_ORIGINS`.
- Le timestamp du message est vérifié (tolérance 30 s) pour éviter les replays.
- Les actions sont validées contre une liste blanche stricte.

### Fichiers concernés
- `src/Http/Middleware/ApplyIFrameSecurityHeaders.php`
- `src/Services/XcsmIFrameService.php` (méthodes `getSecurityHeaders()`, `validatePostMessage()`, `generateCSPHeader()`)

---

## 9. API Embed pour l'iFrame Next.js

### Ce que ça fait
Le plugin expose des endpoints JSON dédiés que l'iFrame XCSM (Next.js) peut appeler pour récupérer le contexte Moodle, les contenus de granules et la progression de l'étudiant.

### Endpoints disponibles
| Méthode | Route | Description |
|---------|-------|-------------|
| `GET` | `/api/xcsm/embed/context/{moodleCourseId}` | Contexte Moodle (cours, utilisateur, rôle, CSRF token) |
| `GET` | `/api/xcsm/embed/granule/{granuleId}` | Contenu JSON d'un granule avec breadcrumb |
| `GET` | `/api/xcsm/embed/progression/{xcsmCoursId}` | Progression de l'étudiant courant |
| `GET` | `/api/xcsm/embed/health` | Health check du plugin (statut DB, version) |

### Fichiers concernés
- `src/Http/Controllers/XcsmEmbedController.php`

---

## 10. Dashboard d'administration et monitoring

### Ce que ça fait
Les administrateurs de Moodle-Client disposent d'un tableau de bord dédié pour surveiller l'état de synchronisation de tous les cours XCSM, déclencher des re-synchronisations manuelles et purger des cours corrompus.

### Informations affichées
- Nombre de cours par statut (`synced`, `syncing`, `error`, `not_synced`)
- Liste paginée des cours avec date de dernière synchronisation
- Statistiques du cache : nombre total de granules, taille HTML en Ko
- Nombre de jobs en attente dans la queue `xcsm`
- Nombre de jobs en échec (`failed_jobs`)
- Indicateur de connectivité à l'API XCSM en temps réel

### Actions disponibles
| Action | Route | Description |
|--------|-------|-------------|
| Re-synchronisation manuelle | `POST /xcsm/admin/sync/{id}` | Redispatche le job de sync |
| Vérification statut API | `GET /xcsm/admin/api-status` | Retourne `{online: true/false}` |
| Purge d'un cours | `DELETE /xcsm/admin/cours/{id}` | Supprime le cache local |

### Fichiers concernés
- `src/Http/Controllers/XcsmAdminController.php`
- `resources/views/xcsm/admin-dashboard.blade.php`

---

## 11. Commande Artisan de synchronisation en masse

### Ce que ça fait
Une commande Artisan permet de déclencher la synchronisation de tous les cours ou d'un sous-ensemble ciblé, utilisable manuellement ou via un planificateur cron.

### Usage
```bash
# Synchroniser tous les cours
php artisan xcsm:sync-all

# Re-synchroniser les cours vieux de +60 minutes
php artisan xcsm:sync-all --stale

# Re-tenter les cours en erreur
php artisan xcsm:sync-all --error

# Synchroniser un cours spécifique
php artisan xcsm:sync-all --cours-id=uuid-du-cours

# Simuler sans exécuter (dry-run)
php artisan xcsm:sync-all --dry-run
```

### Fichiers concernés
- `src/Console/Commands/SyncAllCoursCommand.php`

---

## 12. Monitoring de performance de l'iFrame

### Ce que ça fait
Le plugin enregistre les métriques de chargement de l'iFrame Studio et alerte si le SLO de 2 secondes est dépassé.

### Comment ça marche
- Les temps de chargement sont stockés dans le cache Laravel (`Cache::put`).
- Si le temps de chargement dépasse 2 000 ms, un warning est loggé dans le canal `xcsm`.
- L'endpoint `GET /api/xcsm/embed/health` expose la version et l'état de la connexion DB pour le monitoring externe.

### Fichiers concernés
- `src/Services/XcsmIFrameService.php` (méthodes `recordPerformanceMetrics()`, `getPerformanceStats()`)

---

## 13. Cache offline des cours (Service Worker)

### Ce que ça fait
Un Service Worker enregistré dans le navigateur met en cache les pages du lecteur de cours pour une disponibilité complète hors ligne.

### Comment ça marche
- Le fichier `public/sw.js` est publié à la racine du dossier `public/` de Moodle-Client.
- Il est enregistré automatiquement via le snippet JavaScript ajouté dans le layout Blade.
- Le cache offline a un TTL configurable (par défaut 24 h via `XCSM_OFFLINE_CACHE_TTL_HOURS`).
- `XcsmIFrameService::initializeOfflineCache()` initialise le cache applicatif Laravel pour les données de cours.

### Fichiers concernés
- `public/sw.js`
- `src/Services/XcsmIFrameService.php` (méthodes `initializeOfflineCache()`, `getOfflineCache()`)

---

## 14. Endpoint Django — Arbre complet du cours

### Ce que ça fait
Le plugin fournit le code Python à ajouter dans Django XCSM pour exposer l'arbre complet d'un cours (toute la hiérarchie avec le contenu HTML des granules) en un seul appel API.

### Comment ça marche
- `CoursArbreCompletView` (DRF APIView) expose `GET /api/v1/contenu/cours/{uuid}/`.
- Elle utilise `prefetch_related` pour charger toute la hiérarchie en un minimum de requêtes.
- Seuls les cours publiés (`est_publie=True`) sont exposés.
- L'authentification est par Token Bearer (DRF `TokenAuthentication`).
- `CoursArbreCompletSerializer` sérialise récursivement toute la hiérarchie.

### Fichiers concernés
- `xcsm-backend-additions/views_addition.py`
- `xcsm-backend-additions/serializers_addition.py`

---

## 15. Logging dédié et canal isolé

### Ce que ça fait
Tous les événements du plugin (synchronisations, webhooks, erreurs, performances) sont loggés dans un canal dédié `xcsm`, séparé des logs applicatifs de Moodle-Client.

### Comment ça marche
- Le canal `xcsm` est créé automatiquement par le `XcsmServiceProvider` si absent de `config/logging.php`.
- Les logs sont rotatifs (daily), conservés 14 jours, dans `storage/logs/xcsm.log`.
- Le niveau de log est configurable via `XCSM_LOG_LEVEL` (défaut : `info`).
- Chaque composant préfixe ses logs : `[SyncManager]`, `[WebhookVerifier]`, `[ApiClient]`, `[IFrame]`, `[Job]`, `[Admin]`.

### Fichiers concernés
- `src/XcsmServiceProvider.php` (méthode `ensureLogChannelExists()`)

---

## 16. Client HTTP résilient vers l'API Django

### Ce que ça fait
Toutes les communications HTTP du plugin vers l'API Django XCSM passent par un client Guzzle configuré avec authentification automatique, retry exponentiel et exceptions typées.

### Comment ça marche
- Le header `Authorization: Bearer {token}` est ajouté automatiquement à chaque requête.
- En cas d'erreur 5xx, 429 (rate limit) ou de timeout, le client retente automatiquement avec un backoff exponentiel (1 s, 2 s, 4 s, 8 s...).
- Le header `Retry-After` est respecté pour les réponses 429.
- Deux exceptions typées sont levées : `XcsmOfflineException` (serveur injoignable) et `XcsmApiException` (erreur HTTP 4xx/5xx).
- La méthode `healthCheck()` effectue un GET rapide (timeout 5 s) pour vérifier la connectivité.

### Fichiers concernés
- `src/Services/ApiClient.php`
- `src/Exceptions/XcsmApiException.php`
- `src/Exceptions/XcsmOfflineException.php`

---

## Récapitulatif des routes exposées

### Routes publiques (webhooks — vérification HMAC uniquement)
| Méthode | Route | Fonctionnalité |
|---------|-------|----------------|
| POST | `/xcsm/webhook/publish` | Réception publication cours |
| POST | `/xcsm/webhook/update` | Réception mise à jour cours |
| POST | `/xcsm/webhook/delete` | Réception suppression cours |

### Routes authentifiées (web + auth)
| Méthode | Route | Fonctionnalité |
|---------|-------|----------------|
| GET | `/xcsm-studio/{moodleCourseId}` | Studio enseignant (iFrame) |
| POST | `/xcsm/trigger-sync` | Déclenchement sync depuis iFrame |
| GET | `/xcsm/sync-status/{xcsmCoursId}` | Statut de synchronisation (polling) |
| GET | `/xcsm/reader/cours/{xcsmCoursId}` | Lecteur offline étudiant |
| GET | `/xcsm/reader/cours/{id}/granule/{gid}` | Chargement AJAX d'un granule |
| GET | `/xcsm/recherche` | Page de recherche FULLTEXT |
| GET | `/xcsm/api/recherche` | Recherche FULLTEXT JSON (AJAX) |
| POST | `/xcsm/progression` | Enregistrement consultation granule |
| GET | `/xcsm/progression/{xcsmCoursId}` | Progression étudiant |
| GET | `/xcsm/admin/dashboard` | Dashboard admin |
| POST | `/xcsm/admin/sync/{xcsmCoursId}` | Re-sync manuelle |
| GET | `/xcsm/admin/api-status` | Statut API XCSM |
| DELETE | `/xcsm/admin/cours/{xcsmCoursId}` | Purge cache cours |

### Routes API (Sanctum — pour l'iFrame)
| Méthode | Route | Fonctionnalité |
|---------|-------|----------------|
| GET | `/api/xcsm/embed/context/{moodleCourseId}` | Contexte Moodle pour iFrame |
| GET | `/api/xcsm/embed/granule/{granuleId}` | Granule JSON |
| GET | `/api/xcsm/embed/progression/{xcsmCoursId}` | Progression étudiant JSON |
| GET | `/api/xcsm/embed/health` | Health check |

---

## Récapitulatif des tables MySQL créées

| Table | Description |
|-------|-------------|
| `xcsm_cours` | Cours synchronisés (mapping UUID XCSM ↔ ID Moodle) |
| `xcsm_documents` | Documents sources associés aux cours |
| `xcsm_parties` | Parties pédagogiques d'un cours |
| `xcsm_chapitres` | Chapitres d'une partie |
| `xcsm_sections` | Sections d'un chapitre |
| `xcsm_sous_sections` | Sous-sections d'une section |
| `xcsm_granules` | Granules de contenu HTML (index FULLTEXT) |
| `xcsm_progressions` | Suivi de consultation par étudiant |

---

## Variables d'environnement requises

| Variable | Obligatoire | Description |
|----------|-------------|-------------|
| `XCSM_API_URL` | Oui | URL de l'API Django (`http://...api/v1`) |
| `XCSM_API_TOKEN` | Oui | Token Bearer JWT pour l'API |
| `XCSM_WEBHOOK_SECRET` | Oui | Secret HMAC partagé (min. 32 chars) |
| `XCSM_FRONTEND_URL` | Oui | URL du frontend Next.js (pour l'iFrame) |
| `XCSM_JWT_SECRET` | Non | Secret JWT iFrame (défaut : APP_KEY) |
| `XCSM_ALLOWED_POSTMESSAGE_ORIGINS` | Non | Origines postMessage autorisées |
| `XCSM_ALLOWED_CORS_ORIGINS` | Non | Origines CORS autorisées |
| `XCSM_ADMIN_EMAIL` | Non | Email pour alertes d'échec de sync |
| `XCSM_LOG_LEVEL` | Non | Niveau de log (défaut : `info`) |
| `XCSM_OFFLINE_CACHE_TTL_HOURS` | Non | TTL cache offline (défaut : 24 h) |
| `XCSM_IFRAME_LOAD_SLO_MS` | Non | SLO chargement iFrame (défaut : 2000 ms) |
| `XCSM_SEARCH_SLO_MS` | Non | SLO recherche FULLTEXT (défaut : 100 ms) |
