# XCSM Enricher Plugin — Version Unifiée 1.0.0

Plugin Laravel de synchronisation Offline-First entre **XCSM** (Django) et **Moodle-Client** (Laravel).

## Fonctionnalités

- **Synchronisation automatique** : Webhooks HMAC-SHA256 depuis Django → Job asynchrone → MySQL local
- **Lecteur Offline-First** : Contenu des cours disponible sans connexion internet
- **Recherche FULLTEXT** : Recherche instantanée (< 100ms) dans le contenu des granules
- **Suivi de progression** : Tracking des consultations par étudiant avec sync offline
- **Studio enseignant** : Intégration iFrame du frontend Next.js XCSM
- **Dashboard admin** : Monitoring de l'état de synchronisation des cours
- **Sécurité** : Purification HTML (HTMLPurifier), signature HMAC, anti-replay

## Architecture

```
Cours → Parties → Chapitres → Sections → SousSections → Granules
```

## Prérequis

- PHP ≥ 8.1
- Laravel ≥ 10.0
- MySQL ≥ 5.7 (InnoDB FULLTEXT)
- Queue driver configuré (database ou redis)

## Installation

Voir le guide complet dans `INSTALL.md` ou suivre les étapes ci-dessous.

### 1. Installer le package

```bash
composer require xcsm/enricher-plugin:@dev
```

### 2. Publier la configuration

```bash
php artisan vendor:publish --tag=xcsm-config
```

### 3. Configurer `.env`

```dotenv
XCSM_API_URL=http://localhost:8000/api/v1
XCSM_API_TOKEN=votre_token
XCSM_WEBHOOK_SECRET=votre_secret_hmac_32_chars_minimum
XCSM_FRONTEND_URL=http://localhost:3000
```

### 4. Exécuter les migrations

```bash
php artisan migrate
```

### 5. Lancer le worker

```bash
php artisan queue:work --queue=xcsm,default
```

## Commandes Artisan

```bash
# Synchroniser tous les cours en erreur ou périmés
php artisan xcsm:sync-all --stale --error

# Synchroniser un cours spécifique
php artisan xcsm:sync-all --cours-id=UUID

# Mode simulation (dry-run)
php artisan xcsm:sync-all --dry-run
```

## Tests

```bash
cd xcsm-plugin/
./vendor/bin/phpunit
```

## Structure

```
xcsm-plugin/
├── composer.json
├── config/xcsm.php
├── database/migrations/
├── lang/fr/messages.php
├── moodle-client-patches/
├── public/
├── resources/views/
├── routes/xcsm.php
├── src/
│   ├── Console/Commands/
│   ├── Exceptions/
│   ├── Facades/
│   ├── Http/Controllers/
│   ├── Http/Middleware/
│   ├── Jobs/
│   ├── Models/
│   ├── Services/
│   └── XcsmServiceProvider.php
├── tests/
├── xcsm-backend-additions/
├── .env.example
└── phpunit.xml
```

## Licence

Propriétaire — Équipe 4G-I2027 ENSPY
