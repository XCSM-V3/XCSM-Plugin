# Plugin XCSM pour Moodle-Client
## Présentation générale — Équipe 4G-I2027 ENSPY

---

## Contexte du projet

L'École Nationale Supérieure Polytechnique de Yaoundé (ENSPY) dispose de deux systèmes numériques distincts :

- **XCSM** (eXtended Content & Skills Manager) : la plateforme de création et de gestion de contenus pédagogiques, développée par l'équipe 4G-I2027. C'est là que les enseignants rédigent, organisent et publient leurs cours.
- **Moodle-Client** : la plateforme d'apprentissage utilisée au quotidien par les étudiants pour accéder à leurs cours, suivre leur progression et interagir avec leurs enseignants.

Ces deux systèmes fonctionnaient de façon totalement indépendante. Un enseignant qui publiait un cours dans XCSM devait ensuite, manuellement, reporter ce contenu dans Moodle-Client. Les étudiants ne pouvaient pas accéder aux contenus XCSM depuis leur espace Moodle habituel. Il n'existait aucun suivi automatique de leur progression sur les contenus XCSM.

---

## Problématique

> **Comment permettre aux étudiants d'accéder aux contenus pédagogiques XCSM directement depuis Moodle-Client, sans dupliquer les données, sans imposer de changements lourds à l'équipe Moodle, et en garantissant la disponibilité des contenus même en cas de coupure réseau ?**

Cette problématique soulève plusieurs défis concrets :

- Les deux systèmes sont développés par des équipes différentes, avec des technologies différentes.
- Toute modification directe du code de Moodle-Client crée un risque de régression et une dépendance forte entre les équipes.
- Le réseau n'est pas toujours fiable dans le contexte d'utilisation (campus, connexions mobiles).
- La sécurité des données étudiantes et des contenus pédagogiques doit être garantie.

---

## Notre réponse : le Plugin XCSM

Le **Plugin XCSM** (`xcsm/enricher-plugin` v1.0.0) est un composant logiciel autonome qui s'installe dans Moodle-Client comme un module additionnel. Il apporte toutes les fonctionnalités XCSM à Moodle-Client **sans modifier une seule ligne du code existant** de cette plateforme.

### Principe fondamental

Le plugin agit comme un **pont intelligent** entre les deux systèmes :

```
Enseignant publie dans XCSM
         │
         ▼ notification automatique
    Plugin XCSM (installé dans Moodle-Client)
         │
         ├─► Synchronise le contenu en arrière-plan
         ├─► Le stocke localement pour un accès hors ligne
         └─► Le rend accessible aux étudiants dans Moodle
```

L'enseignant travaille dans XCSM comme d'habitude. L'étudiant accède au contenu depuis Moodle comme d'habitude. Le plugin s'occupe de tout ce qui se passe entre les deux.

---

## Architecture globale

```
┌─────────────────────┐     webhooks      ┌──────────────────────────────────────┐
│   XCSM Backend      │ ─────────────────► │         Moodle-Client                │
│   (Django)          │                   │   + Plugin XCSM (Laravel)            │
│                     │ ◄──────────────── │                                      │
│  Base de données    │   appels API      │   Base de données locale             │
│  des cours          │                   │   (8 tables xcsm_*)                  │
└─────────────────────┘                   └──────────────────────────────────────┘
                                                        │
┌─────────────────────┐                                 │ iFrame sécurisée
│   XCSM Frontend     │ ◄───────────────────────────────┘
│   (Next.js)         │
│  Éditeur de cours   │
└─────────────────────┘
```

**Stack technique** : Laravel 10/11 (plugin + Moodle-Client) · Django 4.x (backend XCSM) · Next.js (frontend XCSM) · MySQL 8.0 · Redis (files d'attente) · Alpine.js (interface réactive)

---

## Fonctionnalités

### 1. Synchronisation automatique des cours

Dès qu'un enseignant publie ou modifie un cours dans XCSM, Moodle-Client est mis à jour automatiquement, sans aucune action manuelle.

**Ce que l'utilisateur gagne :** les étudiants voient toujours la version la plus récente du cours, sans délai. L'enseignant n'a pas à "republier" dans deux systèmes différents.

**Comment ça fonctionne :** XCSM envoie une notification signée cryptographiquement à Moodle-Client dès qu'un cours est publié, modifié ou supprimé. Le plugin vérifie l'authenticité de la notification, puis lance la mise à jour en arrière-plan.

| Événement dans XCSM | Effet dans Moodle-Client |
|---------------------|--------------------------|
| Publication d'un cours | Contenu disponible pour les étudiants |
| Modification d'un cours | Contenu mis à jour automatiquement |
| Suppression d'un cours | Contenu retiré du cache local |

---

### 2. Synchronisation résiliente en arrière-plan

La mise à jour du contenu se fait en tâche de fond, sans jamais ralentir ou bloquer l'accès à Moodle-Client.

**Ce que l'utilisateur gagne :** aucune interruption de service lors des synchronisations. Si une synchronisation échoue (panne réseau, serveur temporairement indisponible), elle est automatiquement relancée.

**Comment ça fonctionne :** le plugin utilise un système de files d'attente (Redis). En cas d'échec, les tentatives sont espacées progressivement (1 min, 5 min, 15 min, 1 h, 4 h). L'administrateur est alerté si une synchronisation échoue définitivement après 24 h.

La hiérarchie complète d'un cours est synchronisée :
```
Cours → Parties → Chapitres → Sections → Sous-Sections → Granules
```

---

### 3. Lecteur de cours intégré dans Moodle

Les étudiants consultent les contenus XCSM directement dans leur interface Moodle habituelle, sans changer d'application.

**Ce que l'utilisateur gagne :** une expérience unifiée. L'étudiant n'a pas à jongler entre deux plateformes. La navigation entre les granules d'un cours est fluide et instantanée.

**Comment ça fonctionne :** le contenu de chaque cours est stocké localement dans la base de données de Moodle-Client lors de la synchronisation. Le lecteur charge la hiérarchie complète du cours et permet de naviguer entre les granules sans rechargement de page.

---

### 4. Disponibilité hors ligne (Offline-First)

Les étudiants peuvent consulter les cours même sans connexion internet.

**Ce que l'utilisateur gagne :** plus de frustration lors des coupures réseau. Le contenu déjà consulté reste accessible en toutes circonstances.

**Comment ça fonctionne :** un Service Worker (composant du navigateur) met en cache les pages de cours lors de la première consultation. Les consultations hors ligne sont enregistrées localement et synchronisées automatiquement à la reconnexion.

---

### 5. Recherche instantanée dans les contenus

Les étudiants et enseignants peuvent rechercher un mot, une notion ou un concept dans l'ensemble des cours synchronisés.

**Ce que l'utilisateur gagne :** retrouver rapidement une information précise dans des centaines de granules de cours, sans quitter Moodle.

**Comment ça fonctionne :** un index de recherche plein texte est maintenu localement dans MySQL. La recherche s'effectue entièrement en local (aucun appel réseau vers XCSM), avec un temps de réponse cible inférieur à 100 ms pour 50 000 granules. Un filtre par cours est disponible.

---

### 6. Suivi automatique de la progression des étudiants

Le plugin enregistre automatiquement quels contenus chaque étudiant a consultés et calcule un pourcentage de progression par cours.

**Ce que l'utilisateur gagne :** l'étudiant visualise sa progression dans chaque cours. L'enseignant peut suivre l'avancement de ses étudiants. La progression est conservée même en cas de consultation hors ligne.

**Comment ça fonctionne :** chaque consultation d'un granule est enregistrée en base de données. Si l'étudiant est hors ligne, la consultation est conservée localement et envoyée au serveur à la reconnexion.

---

### 7. Studio enseignant intégré dans Moodle

Les enseignants accèdent à l'éditeur de cours XCSM directement depuis Moodle-Client, dans une fenêtre intégrée, sans quitter leur interface habituelle.

**Ce que l'utilisateur gagne :** l'enseignant peut créer et modifier ses cours XCSM sans changer d'application. Quand il publie depuis l'éditeur, la synchronisation vers Moodle-Client se déclenche automatiquement.

**Comment ça fonctionne :** l'éditeur XCSM (Next.js) est intégré dans une fenêtre sécurisée (iFrame) au sein de Moodle. Un badge de statut en temps réel indique l'état de la synchronisation (Chargement / Prêt / Synchronisation / Synchronisé / Erreur).

---

### 8. Dashboard d'administration

Les administrateurs de Moodle-Client disposent d'un tableau de bord dédié pour surveiller et piloter l'ensemble des synchronisations XCSM.

**Ce que l'utilisateur gagne :** visibilité complète sur l'état du système. Possibilité d'intervenir manuellement en cas de problème, sans accès au serveur.

**Informations disponibles :**
- État de chaque cours (synchronisé, en cours, en erreur, non synchronisé)
- Date de dernière synchronisation
- Nombre de jobs en attente ou en échec
- Indicateur de connectivité à l'API XCSM en temps réel

**Actions disponibles :**
- Déclencher manuellement la re-synchronisation d'un cours
- Purger le cache local d'un cours
- Vérifier la connectivité à l'API XCSM

---

### 9. Commande de synchronisation en masse

Une commande permet de synchroniser tous les cours ou un sous-ensemble ciblé, utilisable manuellement ou via un planificateur automatique.

**Ce que l'utilisateur gagne :** possibilité de forcer une mise à jour complète de tous les contenus en une seule opération, par exemple après une migration ou une maintenance.

```bash
php artisan xcsm:sync-all              # Tous les cours
php artisan xcsm:sync-all --stale      # Cours non mis à jour depuis +60 min
php artisan xcsm:sync-all --error      # Cours en erreur uniquement
php artisan xcsm:sync-all --dry-run    # Simulation sans exécution
```

---

### 10. Sécurité multicouche

Le plugin implémente plusieurs niveaux de sécurité pour protéger les données étudiantes et les contenus pédagogiques.

**Authentification et intégrité :**
- Les notifications de XCSM vers Moodle sont signées cryptographiquement (HMAC-SHA256). Une notification falsifiée ou rejouée est rejetée automatiquement.
- L'accès à l'éditeur XCSM depuis Moodle utilise un jeton d'accès à durée de vie courte (15 minutes), renouvelé automatiquement.

**Protection de l'interface :**
- Les pages exposant l'éditeur XCSM sont protégées contre le détournement de clics (clickjacking), les injections de contenu et les accès non autorisés.
- Tout le contenu HTML des cours est nettoyé avant stockage pour éliminer tout risque d'injection malveillante.

**Limitation des accès :**
- Les API sont protégées par des limites de débit (rate limiting) pour prévenir les abus.
- Les origines autorisées à communiquer avec le plugin sont définies explicitement dans la configuration.

---

### 11. Monitoring de performance

Le plugin surveille en continu ses propres performances et alerte en cas de dégradation.

**Indicateurs surveillés :**
- Temps de chargement de l'éditeur XCSM (SLO : < 2 secondes)
- Temps de réponse de la recherche (SLO : < 100 ms)
- Connectivité à l'API XCSM

**Logs dédiés :** tous les événements du plugin (synchronisations, erreurs, performances) sont enregistrés dans un fichier de log séparé (`storage/logs/xcsm.log`), sans polluer les logs de Moodle-Client.

---

## Valeur ajoutée pour chaque profil utilisateur

### Pour l'étudiant
- Accès à tous les contenus XCSM depuis son interface Moodle habituelle
- Disponibilité des cours même sans connexion internet
- Recherche instantanée dans l'ensemble des contenus
- Suivi visuel de sa progression dans chaque cours

### Pour l'enseignant
- Publication dans XCSM → disponible dans Moodle automatiquement, sans action supplémentaire
- Accès à l'éditeur XCSM directement depuis Moodle
- Visibilité sur la progression de ses étudiants

### Pour l'administrateur
- Tableau de bord centralisé pour surveiller toutes les synchronisations
- Alertes automatiques en cas d'échec
- Outils de maintenance (re-sync manuelle, purge, diagnostic)
- Logs dédiés pour le débogage

### Pour l'équipe Moodle-Client
- Zéro modification du code existant de Moodle-Client
- Installation en une commande (`composer require xcsm/enricher-plugin`)
- Désinstallation propre sans laisser de traces dans le code métier

---

## Garanties techniques

| Garantie | Valeur |
|----------|--------|
| Temps de réponse de la recherche | < 100 ms (50 000 granules) |
| Temps de chargement de l'éditeur | < 2 secondes |
| Durée maximale de retry en cas d'échec | 24 heures |
| Durée de vie du cache offline | 24 heures (configurable) |
| Durée de vie du jeton iFrame | 15 minutes |
| Fenêtre anti-replay des webhooks | 5 minutes |
| Conservation des logs | 14 jours |

---

## Installation

Le plugin s'installe en trois étapes dans Moodle-Client :

```bash
# 1. Installation du package
composer require xcsm/enricher-plugin

# 2. Exécution des migrations (crée les 8 tables xcsm_*)
php artisan migrate

# 3. Publication des assets (Service Worker, CSS)
php artisan vendor:publish --tag=xcsm-assets
```

Puis configuration des variables d'environnement dans le fichier `.env` :

| Variable | Description |
|----------|-------------|
| `XCSM_API_URL` | Adresse de l'API XCSM |
| `XCSM_API_TOKEN` | Clé d'accès à l'API |
| `XCSM_WEBHOOK_SECRET` | Secret partagé pour les notifications |
| `XCSM_FRONTEND_URL` | Adresse de l'éditeur XCSM |

---

## Structure des données

Le plugin crée 8 tables dans la base de données de Moodle-Client, toutes préfixées `xcsm_` pour éviter tout conflit :

| Table | Contenu |
|-------|---------|
| `xcsm_cours` | Cours synchronisés et leur statut |
| `xcsm_parties` | Parties pédagogiques |
| `xcsm_chapitres` | Chapitres |
| `xcsm_sections` | Sections |
| `xcsm_sous_sections` | Sous-sections |
| `xcsm_granules` | Contenus HTML (avec index de recherche) |
| `xcsm_documents` | Documents sources associés |
| `xcsm_progressions` | Suivi de consultation par étudiant |

Ces tables sont entièrement gérées par le plugin. Elles n'interfèrent pas avec les tables existantes de Moodle-Client.

---

## Conclusion

Le Plugin XCSM résout le problème de la fragmentation entre deux systèmes pédagogiques en créant un pont transparent, sécurisé et résilient. Il apporte à Moodle-Client l'ensemble des fonctionnalités de XCSM — synchronisation automatique, lecture offline, recherche, suivi de progression, studio enseignant — sans imposer de refonte de l'existant.

L'approche "plugin" garantit une intégration non-intrusive, une maintenance indépendante et une évolutivité maîtrisée. Chaque fonctionnalité est isolée, testée et documentée.

---

*Plugin XCSM v1.0.0 — Équipe 4G-I2027 ENSPY*
*Package : `xcsm/enricher-plugin` — Stack : Laravel · Django · Next.js · MySQL*
