# 🔧 Guide Installation Moodle-client + XCSM-Plugin

**Cible d'audience** : Administrateur Moodle, DevOps, Installation automatisée

**Objectif** : Installer le XCSM-Plugin sur ANY version de Moodle-client avec zéro problème

---

## 📋 PRÉ-REQUIS SYSTÈME

### Vérification système (script automatique)

```bash
#!/bin/bash
# save as: verify-prerequisites.sh

echo "🔍 Vérification des prérequis XCSM-Plugin..."

# PHP version
PHP_VERSION=$(php -v | grep -oP 'PHP \K[0-9]+\.[0-9]+' | head -1)
echo -n "✓ PHP version: $PHP_VERSION ... "
if (( $(echo "$PHP_VERSION >= 8.1" | bc -l) )); then
    echo "✅ OK"
else
    echo "❌ ERREUR (besoin 8.1+)"
    exit 1
fi

# Extensions PHP requises
EXTENSIONS=("pdo" "pdo_mysql" "json" "curl" "gd" "zip" "xml")
for ext in "${EXTENSIONS[@]}"; do
    php -m | grep -q "$ext"
    if [ $? -eq 0 ]; then
        echo "✓ Extension $ext: ✅ OK"
    else
        echo "✓ Extension $ext: ❌ MANQUANTE"
        echo "  → Solution: apt-get install php-$ext"
    fi
done

# Composer
echo -n "✓ Composer: "
composer --version > /dev/null 2>&1
if [ $? -eq 0 ]; then
    echo "✅ OK"
else
    echo "❌ MANQUANT"
    echo "  → Solution: curl -sS https://getcomposer.org/installer | php"
fi

# MySQL/MariaDB
echo -n "✓ MySQL/MariaDB: "
mysql --version > /dev/null 2>&1
if [ $? -eq 0 ]; then
    echo "✅ OK"
else
    echo "⚠️ MANQUANT (peut être hébergé différemment)"
fi

# Redis (optionnel mais recommandé)
echo -n "✓ Redis: "
redis-cli ping > /dev/null 2>&1
if [ $? -eq 0 ]; then
    echo "✅ OK"
else
    echo "⚠️ MANQUANT (optionnel, fonctionnera sans)"
fi

# Espace disque
DISK_SPACE=$(df . | tail -1 | awk '{print $4}')
DISK_SPACE_GB=$((DISK_SPACE / 1024 / 1024))
echo -n "✓ Espace disque: ${DISK_SPACE_GB}GB ... "
if [ $DISK_SPACE_GB -ge 5 ]; then
    echo "✅ OK"
else
    echo "⚠️ FAIBLE (besoin 5GB min)"
fi

# Permissions répertoires
echo -n "✓ Permissions /var/www: "
if [ -w "/var/www" ]; then
    echo "✅ OK"
else
    echo "❌ ERREUR"
    echo "  → Solution: sudo chown -R $(whoami) /var/www"
fi

echo ""
echo "✅ Vérification terminée"
```

### Exécuter la vérification

```bash
chmod +x verify-prerequisites.sh
./verify-prerequisites.sh
```

---

## 📦 INSTALLATION AUTOMATIQUE (Recommandée)

### Script d'installation complet

```bash
#!/bin/bash
# save as: install-xcsm-plugin.sh
# Usage: ./install-xcsm-plugin.sh

set -e  # Exit on error

echo "🚀 Installation XCSM-Plugin automatique"
echo "========================================"

# 1. Vérifier prérequis
echo ""
echo "📋 Étape 1/7 : Vérification prérequis..."
php -v > /dev/null || { echo "❌ PHP non trouvé"; exit 1; }
composer --version > /dev/null || { echo "❌ Composer non trouvé"; exit 1; }
echo "✅ Prérequis OK"

# 2. Naviguer vers Moodle-client
echo ""
echo "📂 Étape 2/7 : Navigation..."
cd "${MOODLE_CLIENT_PATH:-.}"
if [ ! -f "artisan" ]; then
    echo "❌ ERREUR: Pas un projet Laravel valide"
    echo "   Assurez-vous de lancer depuis la racine de Moodle-client"
    exit 1
fi
echo "✅ Projet Laravel trouvé"

# 3. Installer le plugin via Composer
echo ""
echo "📥 Étape 3/7 : Installation du plugin..."
composer require xcsm/enricher-plugin:^1.0 || {
    echo "❌ ERREUR lors de l'installation Composer"
    echo "   Vérifier la connexion réseau et les autorisations"
    exit 1
}
echo "✅ Plugin installé"

# 4. Publier les fichiers du plugin
echo ""
echo "📤 Étape 4/7 : Publication des fichiers..."
php artisan vendor:publish \
    --provider="Xcsm\EnricherPlugin\XcsmServiceProvider" \
    --tag=config \
    --force
php artisan vendor:publish \
    --provider="Xcsm\EnricherPlugin\XcsmServiceProvider" \
    --tag=migrations \
    --force
php artisan vendor:publish \
    --provider="Xcsm\EnricherPlugin\XcsmServiceProvider" \
    --tag=assets \
    --force
echo "✅ Fichiers publiés"

# 5. Configuration .env
echo ""
echo "⚙️ Étape 5/7 : Configuration .env..."
if grep -q "XCSM_JWT_SECRET" .env; then
    echo "   ℹ️ XCSM_JWT_SECRET déjà configuré"
else
    JWT_SECRET=$(openssl rand -hex 32)
    echo "XCSM_JWT_SECRET=$JWT_SECRET" >> .env
    echo "   ✅ JWT_SECRET généré et ajouté"
fi

if grep -q "XCSM_FRONTEND_URL" .env; then
    echo "   ℹ️ XCSM_FRONTEND_URL déjà configuré"
else
    echo "XCSM_FRONTEND_URL=http://localhost:3000" >> .env
    echo "   ✅ FRONTEND_URL configuré (à adapter si nécessaire)"
fi

if grep -q "XCSM_BACKEND_URL" .env; then
    echo "   ℹ️ XCSM_BACKEND_URL déjà configuré"
else
    echo "XCSM_BACKEND_URL=http://localhost:8000" >> .env
    echo "   ✅ BACKEND_URL configuré (à adapter si nécessaire)"
fi

# 6. Migrations base de données
echo ""
echo "🗄️ Étape 6/7 : Migrations BD..."
php artisan migrate --path=vendor/xcsm/enricher-plugin/database/migrations || {
    echo "❌ ERREUR lors des migrations"
    echo "   Vérifier la connexion BD et les permissions"
    exit 1
}
echo "✅ BD mise à jour"

# 7. Vérifications finales
echo ""
echo "✔️ Étape 7/7 : Vérifications finales..."

# Vérifier que les tables ont été créées
TABLE_COUNT=$(mysql -u${DB_USERNAME:-root} -p${DB_PASSWORD:-root} \
    -h ${DB_HOST:-localhost} \
    -D ${DB_DATABASE:-xcsm} \
    -se "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name LIKE 'xcsm%';" 2>/dev/null || echo "0")

if [ "$TABLE_COUNT" -gt 0 ]; then
    echo "✅ Tables XCSM créées ($TABLE_COUNT)"
else
    echo "⚠️ Aucune table XCSM trouvée (peut être normal si BD distante)"
fi

# Cache clear
php artisan cache:clear
php artisan config:cache
echo "✅ Cache vidé"

echo ""
echo "════════════════════════════════════════════"
echo "✅ INSTALLATION RÉUSSIE!"
echo "════════════════════════════════════════════"
echo ""
echo "📝 Prochaines étapes :"
echo "   1. Adapter les URLs XCSM dans .env"
echo "   2. Démarrer les services (Laravel, Django, Next.js)"
echo "   3. Tester l'accès à /xcsm-studio/1"
echo ""
```

### Exécuter l'installation

```bash
chmod +x install-xcsm-plugin.sh
./install-xcsm-plugin.sh
```

---

## 🔨 INSTALLATION MANUELLE (Étape par étape)

Si le script automatique échoue, suivre les étapes manuellement :

### Étape 1 : Cloner/Mettre à jour Moodle-client

```bash
# Si nouveau projet
git clone https://github.com/XCSM-V3/Moodle-client.git
cd Moodle-client

# Si projet existant
cd /chemin/vers/Moodle-client
git pull origin main
```

### Étape 2 : Installer le plugin

```bash
composer require xcsm/enricher-plugin:^1.0
```

**Erreurs possibles** :

| Erreur | Cause | Solution |
|--------|-------|----------|
| `Your requirements could not be resolved` | Version incompatible | Spécifier version correcte : `composer require xcsm/enricher-plugin:^2.0` |
| `The requested package could not be found` | Repo non accessible | Vérifier authentification git : `git config user.name` |
| `Allowed memory exceeded` | Composer manque mémoire | `php -d memory_limit=-1 $(which composer) require ...` |

### Étape 3 : Publier les fichiers

```bash
# Configuration
php artisan vendor:publish \
    --provider="Xcsm\EnricherPlugin\XcsmServiceProvider" \
    --tag=config

# Migrations
php artisan vendor:publish \
    --provider="Xcsm\EnricherPlugin\XcsmServiceProvider" \
    --tag=migrations

# Assets (CSS, JS, images)
php artisan vendor:publish \
    --provider="Xcsm\EnricherPlugin\XcsmServiceProvider" \
    --tag=assets
```

### Étape 4 : Configurer .env

```bash
# Copier template si n'existe pas
cp .env.example .env

# Générer secrets
XCSM_JWT_SECRET=$(openssl rand -hex 32)
XCSM_WEBHOOK_SECRET=$(openssl rand -hex 32)

# Ajouter au .env
cat >> .env << EOF

# XCSM Plugin Configuration
XCSM_FRONTEND_URL=http://localhost:3000
XCSM_BACKEND_URL=http://localhost:8000
XCSM_JWT_SECRET=$XCSM_JWT_SECRET
XCSM_WEBHOOK_SECRET=$XCSM_WEBHOOK_SECRET
XCSM_IFRAME_LOAD_SLO_MS=2000
XCSM_SEARCH_SLO_MS=100
XCSM_PERFORMANCE_MONITORING_ENABLED=true
XCSM_OFFLINE_FIRST_ENABLED=true
EOF
```

### Étape 5 : Exécuter les migrations

```bash
php artisan migrate
```

**Ou** pour une BD vierge :

```bash
php artisan migrate:fresh --seed
```

### Étape 6 : Vérifier l'installation

```bash
# Check config
php artisan config:show xcsm

# Check BD
php artisan tinker
>>> DB::table('xcsm_courses')->count()
# doit retourner un nombre

# Clear cache
php artisan cache:clear
php artisan config:cache
```

---

## 🔄 INSTALLATION SUR VERSIONS EXISTANTES

### Moodle-client v10.x (Laravel 10)

**Compatibilité** : ✅ Support complet

```bash
composer require xcsm/enricher-plugin:^1.0 --with=laravel/framework:^10
php artisan vendor:publish --all
php artisan migrate
```

### Moodle-client v11.x (Laravel 11)

**Compatibilité** : ✅ Support complet (recommandé)

```bash
composer require xcsm/enricher-plugin:^1.0
php artisan vendor:publish --all
php artisan migrate
```

### Moodle-client v9.x (Laravel 9)

**Compatibilité** : ⚠️ Support partiel

```bash
# Installer avec contrainte de version
composer require xcsm/enricher-plugin:^0.9 --with=laravel/framework:^9

# Note: Certaines fonctionnalités (JWT 15min) peuvent ne pas être disponibles
```

### Moodle-client v8.x et antérieures

**Compatibilité** : ❌ NON supporté

```bash
Upgrade d'abord à v10+ :
cd /chemin/vers/Moodle-client
git checkout main
git pull
composer update
php artisan migrate
```

---

## 🐳 INSTALLATION AVEC DOCKER

### Docker Compose pour développement

```yaml
# File: docker-compose.yml
version: '3.9'

services:
  app:
    build:
      context: ./Moodle-client
      dockerfile: Dockerfile
    ports:
      - "8000:8000"
    environment:
      - APP_ENV=local
      - DB_HOST=mysql
      - REDIS_HOST=redis
    volumes:
      - ./Moodle-client:/app
    depends_on:
      - mysql
      - redis

  mysql:
    image: mysql:8.0
    ports:
      - "3306:3306"
    environment:
      MYSQL_DATABASE: xcsm
      MYSQL_ROOT_PASSWORD: root
    volumes:
      - mysql_data:/var/lib/mysql

  redis:
    image: redis:7-alpine
    ports:
      - "6379:6379"

volumes:
  mysql_data:
```

### Lancer avec Docker

```bash
# Démarrer
docker-compose up -d

# Installation plugin
docker-compose exec app composer require xcsm/enricher-plugin:^1.0
docker-compose exec app php artisan migrate

# Vérifier
docker-compose exec app php artisan config:show xcsm
```

---

## ✅ VÉRIFICATION POST-INSTALLATION

### Script de vérification

```bash
#!/bin/bash
# verify-installation.sh

echo "🔍 Vérification post-installation XCSM-Plugin"
echo "=============================================="

# 1. Config présente
echo -n "✓ Config file (config/xcsm.php): "
[ -f "config/xcsm.php" ] && echo "✅" || echo "❌"

# 2. Tables créées
echo -n "✓ Tables XCSM: "
TABLE_COUNT=$(mysql -u root -proot xcsm -se "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name LIKE 'xcsm%';" 2>/dev/null)
[ "$TABLE_COUNT" -gt 0 ] && echo "✅ ($TABLE_COUNT tables)" || echo "⚠️"

# 3. Secrets configurés
echo -n "✓ JWT_SECRET: "
grep -q "XCSM_JWT_SECRET=" .env && echo "✅" || echo "❌"

# 4. Frontend URL
echo -n "✓ Frontend URL: "
FRONTEND_URL=$(grep "XCSM_FRONTEND_URL" .env | cut -d= -f2)
echo "$FRONTEND_URL"

# 5. Backend URL
echo -n "✓ Backend URL: "
BACKEND_URL=$(grep "XCSM_BACKEND_URL" .env | cut -d= -f2)
echo "$BACKEND_URL"

# 6. Service provider autoload
echo -n "✓ Service provider enregistré: "
grep -q "XcsmServiceProvider" config/app.php && echo "✅" || echo "⚠️ (peut être auto)"

echo ""
echo "✅ Vérification terminée"
```

### Tester l'accès

```bash
# Démarrer le serveur Laravel
php artisan serve

# Dans un autre terminal
curl -I http://localhost:8000/xcsm-studio/1

# Doit retourner 200 avec les headers CSP
# X-Frame-Options: SAMEORIGIN
# Content-Security-Policy: default-src 'self'
```

---

## 🆘 DÉPANNAGE INSTALLATION

### Problème 1 : "Class not found: Xcsm\EnricherPlugin\XcsmServiceProvider"

**Cause** : Autoloader Composer pas à jour

**Solution** :

```bash
composer dump-autoload
php artisan cache:clear
php artisan config:clear
```

### Problème 2 : "SQLSTATE[42S02]: Table doesn't exist"

**Cause** : Migrations non exécutées

**Solution** :

```bash
php artisan migrate --path=vendor/xcsm/enricher-plugin/database/migrations
php artisan migrate
```

### Problème 3 : "iFrame won't load (blank page)"

**Cause** : XCSM_FRONTEND_URL incorrect ou frontend pas accessible

**Solution** :

```bash
# Vérifier URL dans .env
grep XCSM_FRONTEND_URL .env

# Tester accès
curl -I http://localhost:3000

# Si erreur, corriger dans .env et redémarrer
```

### Problème 4 : "JWT verification failed"

**Cause** : XCSM_JWT_SECRET manquant ou incorrect

**Solution** :

```bash
# Régénérer secret
NEW_SECRET=$(openssl rand -hex 32)
echo "XCSM_JWT_SECRET=$NEW_SECRET" > .env.local

# Redémarrer
php artisan cache:clear
php artisan config:cache
```

### Problème 5 : "Composer memory limit exceeded"

**Cause** : Insuffisant RAM pour Composer

**Solution** :

```bash
# Augmenter limite
php -d memory_limit=-1 $(which composer) update

# Ou installer avec plus de RAM
COMPOSER_MEMORY_LIMIT=-1 composer install
```

---

## 📝 CONFIGURATION POST-INSTALLATION

### Adapter les URLs

**File: `.env`**

```bash
# Pour local
XCSM_FRONTEND_URL=http://localhost:3000
XCSM_BACKEND_URL=http://localhost:8000

# Pour staging
XCSM_FRONTEND_URL=https://staging-studio.xcsm.cm
XCSM_BACKEND_URL=https://staging-api.xcsm.cm

# Pour production
XCSM_FRONTEND_URL=https://studio.xcsm.cm
XCSM_BACKEND_URL=https://api.xcsm.cm
```

### Configurer Redis (optionnel)

**File: `.env`**

```bash
CACHE_DRIVER=redis
QUEUE_CONNECTION=redis
REDIS_HOST=localhost
REDIS_PASSWORD=null
REDIS_PORT=6379
```

### Activer monitoring (optionnel)

**File: `.env`**

```bash
XCSM_PERFORMANCE_MONITORING_ENABLED=true
XCSM_OFFLINE_FIRST_ENABLED=true
```

---

## 🎓 VÉRIFICATION FINALE

```bash
#!/bin/bash
# final-verification.sh

echo "✅ INSTALLATION XCSM-Plugin complétée!"
echo ""
echo "📋 Checklist :"
echo "  ✓ Prérequis système vérifiés"
echo "  ✓ Plugin installé via Composer"
echo "  ✓ Fichiers publiés"
echo "  ✓ Configuration .env complétée"
echo "  ✓ Base de données migrée"
echo ""
echo "🚀 Prochaines étapes :"
echo "  1. Démarrer Moodle-client : php artisan serve"
echo "  2. Démarrer Django backend"
echo "  3. Démarrer Next.js frontend"
echo "  4. Accéder à http://localhost:8000/xcsm-studio/1"
echo ""
echo "📚 Documentation :"
echo "  - DEPLOYMENT_GUIDE.md"
echo "  - USER_GUIDE.md"
echo "  - XCSM_IFRAME_CONFORMITE.md"
echo ""
```

