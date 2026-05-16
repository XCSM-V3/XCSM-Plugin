# 📖 Guide Utilisation Complet - XCSM-Plugin

## 🎯 Vue d'ensemble

Ce guide couvre **tous les cas d'usage** du plugin XCSM-Plugin pour les rôles :
- **Enseignants** : Créer, éditer, publier des cours
- **Étudiants** : Consulter, rechercher, progresser
- **Administrateurs** : Monitorer, configurer, maintenir

---

## 👨‍🏫 GUIDE ENSEIGNANT

### CAS D'USAGE 1 : Créer un nouveau cours

#### Prérequis
- ✅ Authentifiée sur Moodle-client
- ✅ Rôle : Enseignant ou Créateur de cours
- ✅ Backend XCSM accessible

#### Étapes

**1. Accéder à l'interface Studio**

```
Navigation : Tableau de bord → Cours → Créer un cours
URL directe : /xcsm-studio/1
```

**2. L'iFrame Studio XCSM se charge**

Après 1-2 secondes, vous devez voir :
- ✅ En-tête "XCSM Studio"
- ✅ Bouton "Créer cours"
- ✅ Mode édition prêt

**3. Remplir les informations du cours**

```
Titre du cours : "Mathématiques I"
Description : "Introduction aux fonctions"
Niveau : "Lycée"
Durée estimée : "20h"
```

**4. Ajouter le contenu**

- Uploader un PDF/DOCX ou écrire directement
- Le plugin tranforme automatiquement en granules
- Attendre le traitement (~30s pour petit doc)

**5. Publier le cours**

Cliquer "Publier" → Le plugin sync avec Moodle → Cours disponible pour étudiants

#### Points clés (Exigences)

| Exigence | Détail |
|----------|--------|
| **EF-01** | iFrame se charge < 2s |
| **EF-03** | Vous pouvez éditer le cours |
| **ENF-01** | Chargement iFrame < 2s |
| **ENF-04** | CSP headers appliqués |

#### Troubleshooting

**Problème** : "iFrame doesn't load"
- ✅ Solution : Vérifier que XCSM_FRONTEND_URL est correct dans .env
- ✅ Vérifier que http://localhost:3000 est accessible

**Problème** : "Cannot publish"
- ✅ Solution : Vérifier que JWT_SECRET est configuré
- ✅ Vérifier que backend Django répond

---

### CAS D'USAGE 2 : Éditer un cours existant

#### Prérequis
- ✅ Cours déjà créé et synchronisé
- ✅ Vous êtes propriétaire du cours

#### Étapes

**1. Accéder au studio d'édition**

```
URL : /xcsm-studio/{course_id}
```

**2. L'interface charge le cours existant**

Vous voyez :
- Titre du cours
- Structure hiérarchique (Parties → Chapitres → Sections → Granules)
- Éditeur TipTap pour modifier le contenu

**3. Effectuer les modifications**

```
- Éditer titre/description
- Ajouter/supprimer sections
- Modifier le contenu des granules
- Réorganiser l'ordre (drag-drop)
```

**4. Sauvegarder et publier**

- "Enregistrer en brouillon" → Sauvegarde locale
- "Publier" → Synchronise avec Moodle et étudiants

#### Points clés

| Exigence | Détail |
|----------|--------|
| **EF-02** | postMessage bi-directionnel fonctionne |
| **EF-03** | Édition de cours opérationnelle |
| **EF-08** | Indicateur sync temps réel |

---

### CAS D'USAGE 3 : Uploaden document volumineux

#### Prérequis
- ✅ Document PDF/DOCX < 50MB
- ✅ Connection réseau stable

#### Étapes

**1. Accéder à l'upload**

```
Studio → Menu → Importer document
```

**2. Sélectionner le fichier**

```
Formats supportés : PDF, DOCX, TXT
Taille max : 50MB
```

**3. Attendre le traitement**

Le plugin :
- Extrait images et structure
- Génère granules automatiquement (avec IA)
- Crée hiérarchie Parties → Chapitres → Sections

**4. Valider et publier**

- Vérifier que la structure est correcte
- Ajuster si besoin
- Publier

#### Points clés

| Exigence | Détail |
|----------|--------|
| **EF-06** | Webhooks notification reçue |
| **ENF-01** | Traitement < 2s pour docs petits |
| **ENF-03** | No XSS vulnerabilities (upload safe) |

---

### CAS D'USAGE 4 : Suivre la progression étudiants

#### Accès

```
Studio → Analytics → Progression
```

#### Données disponibles

```
Pour chaque étudiant :
- Nombre de granules consultés
- Durée de consultation
- Dernière accès
- Taux de complétion (%)
- QCM réussis
```

#### Actions

- Filtrer par étudiant
- Exporter rapport CSV
- Envoyer notifications

#### Points clés

| Exigence | Détail |
|----------|--------|
| **EF-04** | Suivi progression offline enregistré |
| **EF-08** | Stats temps réel disponibles |

---

## 👨‍🎓 GUIDE ÉTUDIANT

### CAS D'USAGE 1 : Consulter un cours

#### Accès

```
Navigation : Mes cours → [Cours XCSM] → Ouvrir
URL : /xcsm/reader/cours/{xcsmCoursId}
```

#### Interface

```
Colonne gauche : Arborescence (Parties → Chapitres → Sections)
Colonne centrale : Contenu granule (avec images, formules)
Colonne droite : Annotations personnelles
```

#### Navigation

```
Clavier :
- ↓ / ↑ : Granule suivant/précédent
- ESC : Fermer annotations
- Ctrl+F : Rechercher dans le cours

Souris :
- Cliquer titre pour accéder
- Drag-drop notes personnelles
```

#### Points clés

| Exigence | Détail |
|----------|--------|
| **EF-07** | Contenu accessible offline |
| **EF-05** | Recherche < 100ms |
| **ENF-02** | Interface WCAG AA compliant |
| **ENF-08** | Design responsive (mobile OK) |

---

### CAS D'USAGE 2 : Rechercher dans un cours

#### Accès

```
Lecteur → Champ "Rechercher..."
```

#### Utilisation

```
Recherche simple : "fonctions"
Recherche avancée : '"théorème de Pythagore"' (phrase exacte)
```

#### Résultats

```
- Titre granule
- Extrait pertinent (100 caractères)
- Lien vers granule
- Temps : < 100ms
```

#### Points clés

| Exigence | Détail |
|----------|--------|
| **EF-05** | Recherche FULLTEXT < 100ms |
| **ENF-03** | Pas d'injection SQL |

---

### CAS D'USAGE 3 : Prendre des notes personnelles

#### Accès

```
Lecteur → Panneau "Mes notes" (droite)
```

#### Fonctionnalités

```
✍️ Ajouter note : Cliquer "+" et taper
📌 Lier à granule : Fait automatiquement
💾 Sauvegarder : Auto-sync offline
🔍 Rechercher notes : Champ de recherche
```

#### Offline-First

```
Sans internet :
- Notes sauvegardées en local (IndexedDB)
- Synchronisation auto à la reconnexion
- Aucune perte de données
```

#### Points clés

| Exigence | Détail |
|----------|--------|
| **EF-04** | Offline-first opérationnel |
| **EF-07** | Données persistes même offline |
| **ENF-09** | IndexedDB/localStorage utilisé |

---

### CAS D'USAGE 4 : Résoudre QCM

#### Accès

```
Lecteur → Granule avec QCM → "Démarrer Quiz"
```

#### Interface QCM

```
Questions : Une par écran
Réponses : Choix multiples ou texte libre
Feedback : Immédiat après chaque réponse
Score : Calculé automatiquement
```

#### Points clés

| Exigence | Détail |
|----------|--------|
| **EF-04** | Progression QCM sauvegardée |
| **ENF-02** | UX accessible et intuitive |

---

## 👨‍💼 GUIDE ADMINISTRATEUR

### CAS D'USAGE 1 : Configurer le Plugin

#### Accès

```
Admin → XCSM → Configuration
```

#### Paramètres clés

```
XCSM_FRONTEND_URL=http://localhost:3000
XCSM_BACKEND_URL=http://localhost:8000
XCSM_JWT_SECRET=<secret-jwt>
XCSM_WEBHOOK_SECRET=<secret-webhook>

XCSM_IFRAME_LOAD_SLO_MS=2000
XCSM_SEARCH_SLO_MS=100
```

#### Vérifier la santé

```
Admin → XCSM → Santé
- ✅ Backend accessible
- ✅ Webhooks fonctionnels
- ✅ Cache Redis OK
- ✅ BD MySQL OK
```

#### Points clés

| Exigence | Détail |
|----------|--------|
| **ENF-04** | CSP headers configurés |
| **ENF-06** | X-Frame-Options appliqué |

---

### CAS D'USAGE 2 : Monitorer les performances

#### Dashboard

```
Admin → XCSM → Monitoring
```

#### Métriques

```
iFrame Load Times (dernière heure) :
- Min : 1200ms
- Moyenne : 1600ms
- Max : 2100ms
- % SLO OK : 98%

Recherche FULLTEXT :
- Min : 45ms
- Moyenne : 78ms
- Max : 145ms
- % SLO OK : 95%

Queue jobs :
- Traitement docs : 234 réussis, 2 erreurs
- Sync webhooks : 1023 traités
```

#### Alertes

```
⚠️ Alerte Performance : iFrame > 2s (15:30 UTC)
❌ Erreur Webhook : Signature HMAC invalide (x 3)
⚠️ Rate Limit : 50 requêtes/min dépassé
```

#### Points clés

| Exigence | Détail |
|----------|--------|
| **ENF-01** | SLO monitoring en place |
| **ENF-10** | Rate limiting actif |

---

### CAS D'USAGE 3 : Gérer les utilisateurs

#### Actions

```
Assigner rôle enseignant : Admin → Utilisateurs → [User] → Rôle
Désactiver utilisateur : Cliquer "Désactiver"
Réinitialiser password : Envoyer reset link
```

#### Points clés

| Exigence | Détail |
|----------|--------|
| **ENF-03** | Pas de faille auth |
| **ENF-06** | Isolation iFrame par utilisateur |

---

### CAS D'USAGE 4 : Backups & Disaster Recovery

#### Backup automatique

```
Tous les jours 2h UTC :
- MySQL dump → S3
- MongoDB backup → S3
- Fichiers upload → S3
Retention : 30 jours
```

#### Restauration manuelle

```
# Restaurer depuis backup
mysql xcsm_moodle < backup_20260515.sql

# Vérifier intégrité
php artisan db:integrity-check

# Re-sync
php artisan xcsm:sync-all
```

---

## 🔐 SÉCURITÉ & CONFORMITÉ

### EF-06 : Webhook HMAC-SHA256

**Fonctionnement côté Admin**

```
1. Django backend pousse changement
2. Envoie request POST à /xcsm/webhook/publish
3. Signature : HMAC-SHA256(payload, secret)
4. Laravel valide la signature
5. Si valide → Sync locale effectuée
```

**Vérifier** :

```
Logs : tail -f storage/logs/xcsm.log
Chercher : "Webhook HMAC verified"
```

### ENF-03 : Sécurité XSS/CSRF

**Protections en place**

```
✅ CSP headers stricts
✅ HTMLPurifier sur tous les uploads
✅ CSRF tokens sur tous les formulaires
✅ Paramètres échappés automatiquement
✅ No eval() ou code dynamique
```

**Tester** :

```bash
# Vérifier CSP
curl -I http://localhost/xcsm-studio/1 | grep CSP

# Tester XSS (doit être bloqué)
curl -X POST http://localhost/xcsm/api/granule \
  -d '{"titre":"<script>alert(1)</script>"}'
# Résultat : <script> tags strippés
```

### ENF-04 & ENF-05 : CSP & CORS

**CSP appliqué**

```
default-src 'self'
frame-src http://localhost:3000
connect-src 'self' http://localhost:8000
```

**CORS appliqué**

```
Origines autorisées :
- http://localhost:3000 (DEV)
- https://studio.xcsm.cm (PROD)

Rejected :
- https://attacker.com (403 Forbidden)
```

---

## 📊 CAS LIMITES & EDGE CASES

### Edge Case 1 : Offline sans données pré-cachées

**Scénario** : Étudiant se déconnecte sans avoir visité le cours

**Résultat** : 
- ✅ Peut toujours accéder à la page lecteur
- ⚠️ Contenu vide (pas en cache)
- Message : "Données non disponibles offline"

**Solution** : 
- Enseignant force le caching : Admin → Précharger courses

### Edge Case 2 : Webhook rejeté (signature invalide)

**Scénario** : Django envoie webhook avec mauvaise signature

**Résultat** :
- ✅ Webhook rejeté (401 Unauthorized)
- ✅ Email admin : "Webhook signature verification failed"
- ✅ Log : Tentative enregistrée

**Solution** :
- Admin : Vérifier XCSM_WEBHOOK_SECRET identique dans .env Django

### Edge Case 3 : Recherche lente (> 100ms)

**Scénario** : Cours très volumineux (10000+ granules)

**Résultat** :
- ⚠️ Temps de réponse : ~250ms
- 📊 Admin alerté : "Search SLO exceeded"

**Solution** :
- Admin : Indexer la BD : `php artisan db:optimize`
- Ou diviser le cours en plusieurs plus petits

### Edge Case 4 : iFrame sandbox restrictions

**Scénario** : Frontend tente d'accéder à localStorage parent

**Résultat** :
- ✅ Bloqué par sandbox
- ✅ Message console : "Access denied"

**Solution** :
- Utiliser postMessage protocol (déjà implémenté)

---

## ✅ MATRICE DE COUVERTURE EXIGENCES

```
┌─────────────────────────────────────────────────────────────┐
│ Exigence │ CAS D'USAGE COUVERT BY                          │
├─────────────────────────────────────────────────────────────┤
│ EF-01    │ Créer cours, Éditer cours                        │
│ EF-02    │ Publier cours (postMessage)                      │
│ EF-03    │ Créer/Éditer cours                               │
│ EF-04    │ Prendre notes (offline)                          │
│ EF-05    │ Rechercher cours                                 │
│ EF-06    │ Webhook HMAC validation                          │
│ EF-07    │ Lecture offline                                  │
│ EF-08    │ Statut sync en temps réel                        │
├─────────────────────────────────────────────────────────────┤
│ ENF-01   │ Monitoring perf iFrame                           │
│ ENF-02   │ WCAG AA dans lecteur                             │
│ ENF-03   │ Sécurité XSS/CSRF                                │
│ ENF-04   │ CSP headers                                      │
│ ENF-05   │ CORS restreint                                   │
│ ENF-06   │ X-Frame-Options                                  │
│ ENF-07   │ JWT expiration                                   │
│ ENF-08   │ Responsive design                                │
│ ENF-09   │ Offline cache                                    │
│ ENF-10   │ Rate limiting                                    │
└─────────────────────────────────────────────────────────────┘
```

---

## 📞 SUPPORT

Pour chaque problème, consulter :
1. **Logs** : `tail -f storage/logs/xcsm.log`
2. **Health check** : Admin → XCSM → Santé
3. **Documentation** : [DEPLOYMENT_GUIDE.md](DEPLOYMENT_GUIDE.md)
4. **Tests** : Exécuter suite de tests conformité

