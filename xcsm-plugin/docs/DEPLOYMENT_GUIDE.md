# 🚀 Guide de Déploiement - XCSM-Plugin v3.0

## 📌 Prérequis

### Serveur/Machine

```
OS: Linux (Ubuntu 20.04+), macOS 12+, ou Windows 10+ (WSL2)
RAM: 2GB minimum
Disk: 5GB libre
Docker: 20.10+ (optionnel mais recommandé)
```

### Logiciels Requis

```bash
# Obligatoire
PHP 8.1+
Composer 2.5+
Laravel 11+
Node.js 18+ (pour frontend Next.js)
MySQL 8.0+ ou PostgreSQL 13+
Redis 5.0+ (pour cache/queue)

# Optionnel (mais recommandé)
Docker & Docker Compose
Git 2.35+
SonarQube 10+ (pour analyse qualité)
```

### Vérifier les versions

```bash
php --version                  # >= 8.1.0
composer --version             # >= 2.5.0
node --version                 # >= 18.0.0
mysql --version                # >= 8.0.0
redis-cli --version            # >= 5.0.0
```

---

## 📦 DÉPLOIEMENT LOCAL (Développement)

### Étape 1 : Cloner le Repo

```bash
# Depuis le repo XCSM-Plugin
git clone https://github.com/XCSM-V3/XCSM-Plugin.git
cd XCSM-Plugin/xcsm-plugin

# Ou depuis un projet Moodle-client existant
# (Le plugin est une dépendance composer)
```

### Étape 2 : Installer les Dépendances

```bash
# PHP dépendances du plugin
composer install

# Ajouter dans un projet Moodle-client
cd ../../Moodle-client
composer require xcsm/enricher-plugin:^1.0
```

### Étape 3 : Configuration Environnement

```bash
# Copier le template
cp .env.example .env

# Générer les secrets
XCSM_JWT_SECRET=$(openssl rand -hex 32)
XCSM_WEBHOOK_SECRET=$(openssl rand -hex 32)

# Éditer .env
nano .env

# Variables critiques à remplir
XCSM_FRONTEND_URL=http://localhost:3000
XCSM_BACKEND_URL=http://localhost:8000
XCSM_JWT_SECRET=$XCSM_JWT_SECRET
XCSM_WEBHOOK_SECRET=$XCSM_WEBHOOK_SECRET
```

### Étape 4 : Publier la Configuration

```bash
# Depuis le project Moodle-client
php artisan vendor:publish \
  --provider="Xcsm\EnricherPlugin\XcsmServiceProvider" \
  --tag=config

# Vérifier que config/xcsm.php a été créé
ls -la config/xcsm.php
```

### Étape 5 : Migrer la Base de Données

```bash
# Créer les tables du plugin
php artisan migrate --path=vendor/xcsm/enricher-plugin/database/migrations

# Vérifier les tables
mysql -u root xcsm_moodle -e "SHOW TABLES LIKE 'xcsm%';"
```

### Étape 6 : Lancer les Services

```bash
# Terminal 1 : Frontend Next.js
cd XCSM-V2-front
npm install
npm run dev    # http://localhost:3000

# Terminal 2 : Backend Django
cd XCSM-V2-back
pip install -r requirements.txt
python manage.py runserver    # http://localhost:8000

# Terminal 3 : Moodle-client Laravel
cd Moodle-client
php artisan serve    # http://localhost:8000

# Terminal 4 : Queue worker (optionnel)
php artisan queue:work --queue=xcsm
```

### Étape 7 : Tester

```bash
# Vérifier que l'API Django répond
curl http://localhost:8000/api/v1/health

# Vérifier que le frontend charge
curl http://localhost:3000

# Accéder à l'iFrame Studio
# http://localhost/xcsm-studio/1
```

---

## 🐳 DÉPLOIEMENT DOCKER (Développement & Production)

### Étape 1 : Créer le Dockerfile du Plugin

**File: `XCSM-Plugin/xcsm-plugin/Dockerfile.dev`**

```dockerfile
FROM php:8.3-fpm-alpine

# Dépendances système
RUN apk add --no-cache \
    composer \
    mysql-client \
    postgresql-client \
    git \
    zip \
    unzip \
    curl

# Extensions PHP
RUN docker-php-ext-install pdo pdo_mysql pdo_pgsql

# Workdir
WORKDIR /app

# Copier code
COPY . .

# Installer dépendances
RUN composer install

EXPOSE 9000

CMD ["php-fpm"]
```

### Étape 2 : Docker Compose avec tous les services

**File: `docker-compose.dev.yml`**

```yaml
version: '3.9'

services:
  # MySQL
  mysql:
    image: mysql:8.0
    ports:
      - "3306:3306"
    environment:
      MYSQL_ROOT_PASSWORD: root
      MYSQL_DATABASE: xcsm_moodle
    volumes:
      - mysql_data:/var/lib/mysql
    healthcheck:
      test: ["CMD", "mysqladmin", "ping", "-h", "localhost"]
      interval: 10s
      timeout: 5s
      retries: 5

  # Redis
  redis:
    image: redis:7-alpine
    ports:
      - "6379:6379"
    volumes:
      - redis_data:/data
    healthcheck:
      test: ["CMD", "redis-cli", "ping"]
      interval: 10s
      timeout: 5s
      retries: 5

  # PostgreSQL (optionnel, pour Django)
  postgres:
    image: postgres:15-alpine
    ports:
      - "5432:5432"
    environment:
      POSTGRES_DB: xcsm
      POSTGRES_USER: xcsm
      POSTGRES_PASSWORD: xcsm
    volumes:
      - postgres_data:/var/lib/postgresql/data

  # Moodle-client (Laravel)
  moodle-client:
    build:
      context: ./Moodle-client
      dockerfile: Dockerfile
    ports:
      - "8000:8000"
    environment:
      DB_HOST: mysql
      REDIS_HOST: redis
      XCSM_FRONTEND_URL: http://localhost:3000
      XCSM_BACKEND_URL: http://localhost:8001
    depends_on:
      mysql:
        condition: service_healthy
      redis:
        condition: service_healthy
    volumes:
      - ./Moodle-client:/app
    command: php artisan serve --host=0.0.0.0 --port=8000

  # XCSM Backend (Django)
  xcsm-backend:
    build:
      context: ./XCSM-V2-back
      dockerfile: Dockerfile
    ports:
      - "8001:8000"
    environment:
      DEBUG: "True"
      DATABASE_URL: postgresql://xcsm:xcsm@postgres:5432/xcsm
      REDIS_URL: redis://redis:6379
    depends_on:
      postgres:
        condition: service_healthy
      redis:
        condition: service_healthy
    volumes:
      - ./XCSM-V2-back:/app
    command: python manage.py runserver 0.0.0.0:8000

  # XCSM Frontend (Next.js)
  xcsm-frontend:
    build:
      context: ./XCSM-V2-front
      dockerfile: Dockerfile
    ports:
      - "3000:3000"
    volumes:
      - ./XCSM-V2-front:/app
    command: npm run dev

volumes:
  mysql_data:
  redis_data:
  postgres_data:

networks:
  default:
    name: xcsm-network
```

### Étape 3 : Lancer l'environnement Docker

```bash
# Démarrer tous les services
docker-compose -f docker-compose.dev.yml up -d

# Vérifier les logs
docker-compose -f docker-compose.dev.yml logs -f moodle-client

# Accéder à Moodle-client
# http://localhost:8000

# Arrêter
docker-compose -f docker-compose.dev.yml down
```

---

## 🏢 DÉPLOIEMENT PRODUCTION

### Étape 1 : Variables d'Environnement Production

**File: `.env.production`**

```bash
APP_ENV=production
APP_DEBUG=false
APP_URL=https://moodle.xcsm.cm

# XCSM
XCSM_FRONTEND_URL=https://studio.xcsm.cm
XCSM_BACKEND_URL=https://api.xcsm.cm
XCSM_JWT_SECRET=<généré-openssl>
XCSM_WEBHOOK_SECRET=<généré-openssl>

# Base de données
DB_CONNECTION=mysql
DB_HOST=prod-db.internal
DB_DATABASE=xcsm_prod
DB_USERNAME=xcsm_user
DB_PASSWORD=<mot-de-passe-complexe>

# Redis
REDIS_HOST=prod-redis.internal
REDIS_PASSWORD=<mot-de-passe-complexe>

# Email
MAIL_MAILER=smtp
MAIL_HOST=smtp.sendgrid.net
MAIL_USERNAME=apikey
MAIL_PASSWORD=<sendgrid-key>

# Monitoring
SENTRY_DSN=https://<sentry-key>

# SSL
FORCE_HTTPS=true
HSTS_MAX_AGE=31536000

# Rate limiting
RATE_LIMIT_ENABLED=true
RATE_LIMIT_PER_MINUTE=60
```

### Étape 2 : Kubernetes Deployment (optionnel)

**File: `k8s/xcsm-plugin-deployment.yaml`**

```yaml
apiVersion: apps/v1
kind: Deployment
metadata:
  name: xcsm-plugin
  namespace: xcsm
spec:
  replicas: 3
  selector:
    matchLabels:
      app: xcsm-plugin
  template:
    metadata:
      labels:
        app: xcsm-plugin
    spec:
      containers:
      - name: php-fpm
        image: xcsm/moodle-client:latest
        ports:
        - containerPort: 9000
        env:
        - name: APP_ENV
          value: production
        - name: DB_HOST
          valueFrom:
            secretKeyRef:
              name: xcsm-secrets
              key: db-host
        - name: DB_PASSWORD
          valueFrom:
            secretKeyRef:
              name: xcsm-secrets
              key: db-password
        resources:
          requests:
            memory: "512Mi"
            cpu: "500m"
          limits:
            memory: "1Gi"
            cpu: "1000m"
        livenessProbe:
          httpGet:
            path: /health
            port: 9000
          initialDelaySeconds: 30
          periodSeconds: 10
        readinessProbe:
          httpGet:
            path: /ready
            port: 9000
          initialDelaySeconds: 10
          periodSeconds: 5
```

### Étape 3 : Vérification Santé Production

```bash
# Health check endpoint
curl https://api.xcsm.cm/health

# Vérifier HTTPS/TLS
openssl s_client -connect studio.xcsm.cm:443 -showcerts

# Vérifier headers sécurité
curl -I https://studio.xcsm.cm | grep -E "(X-Frame|CSP|HSTS)"

# Vérifier certificat SSL
curl -I https://moodle.xcsm.cm/xcsm-studio/1
```

---

## 🔄 MISE À JOUR & ROLLBACK

### Mise à Jour Mineure (Bug fixes)

```bash
# 1. Backup DB
mysqldump -u root xcsm_moodle > backup_v3.0.1_$(date +%s).sql

# 2. Mise à jour code
git pull origin main
composer update xcsm/enricher-plugin

# 3. Migrations
php artisan migrate

# 4. Cache clear
php artisan cache:clear
php artisan config:cache

# 5. Tests
php artisan test

# 6. Deploy
# (Selon votre pipeline CI/CD)
```

### Mise à Jour Majeure (Nouvelles features)

```bash
# 1. Staging environment
# Déployer sur https://staging.xcsm.cm

# 2. Tests complets
php artisan test --parallel

# 3. Validation utilisateurs
# Tests d'acceptation par l'équipe

# 4. Backup production
aws s3 sync /var/lib/mysql s3://xcsm-backups/production/

# 5. Déploiement blue-green
# Nouvelle version sur "green", puis switch traffic

# 6. Monitoring
# Surveiller logs et métriques 1h après deploy
tail -f /var/log/xcsm/app.log
```

### Rollback

```bash
# En cas de problème
git revert HEAD~1
git push origin main

# Ou restaurer DB backup
mysql xcsm_moodle < backup_v3.0.0_1715734890.sql

# Redémarrer services
docker-compose restart moodle-client
php artisan cache:clear
```

---

## 🔧 MAINTENANCE OPÉRATIONNELLE

### Monitoring & Alertes

```bash
# Logs en temps réel
tail -f storage/logs/xcsm.log

# Erreurs critiques
grep ERROR storage/logs/xcsm.log

# Performance
php artisan queue:work --queue=xcsm --timeout=60

# DB optimization
mysqlcheck -u root -p xcsm_moodle --optimize
```

### Backups Automatiques

```bash
# Cron job (tous les jours à 2h)
0 2 * * * /home/xcsm/backup-db.sh

# Script backup
#!/bin/bash
BACKUP_DIR="/backups/xcsm"
DATE=$(date +\%Y\%m\%d_\%H\%M\%S)
mysqldump -u root xcsm_moodle | gzip > $BACKUP_DIR/moodle_$DATE.sql.gz

# Garder 30 derniers backups
find $BACKUP_DIR -name "*.sql.gz" -mtime +30 -delete
```

### Certificats SSL Automatiques

```bash
# Let's Encrypt via Certbot
certbot certonly --standalone \
  -d moodle.xcsm.cm \
  -d studio.xcsm.cm \
  -d api.xcsm.cm

# Renouvellement automatique
0 12 * * * certbot renew --quiet
```

---

## ✅ CHECKLIST DÉPLOIEMENT

### Avant le Déploiement

- [ ] Tests unitaires passent (100% pass rate)
- [ ] Tests d'intégration passent
- [ ] Tests système passent
- [ ] Tests d'acceptation validés par Product Owner
- [ ] Code review approuvé (2 approbations min)
- [ ] SonarQube quality gate passé
- [ ] Pas de secrets en hardcoded
- [ ] Performance benchmark OK (< 2s iFrame)
- [ ] Sécurité scan OK (0 critical issues)
- [ ] Documentation à jour
- [ ] Changelog généré
- [ ] Backup DB effectué
- [ ] Plan de rollback préparé

### Après le Déploiement

- [ ] Health checks passent
- [ ] Logs : aucune erreur critique
- [ ] Performance baseline atteint
- [ ] Utilisateurs peuvent créer/éditer cours
- [ ] Webhooks fonctionnent
- [ ] Notifications email envoyées
- [ ] Monitoring alerts en place
- [ ] Incident response team en alerte

---

## 🆘 DÉPANNAGE DÉPLOIEMENT

### Erreur : "Cannot connect to database"

```bash
# Vérifier connexion MySQL
mysql -u root -p -h localhost

# Vérifier env vars
grep DB_ .env

# Vérifier firewall
sudo ufw allow 3306

# Redémarrer MySQL
sudo systemctl restart mysql
```

### Erreur : "JWT Secret not found"

```bash
# Vérifier .env
grep XCSM_JWT_SECRET .env

# Régénérer si manquant
echo "XCSM_JWT_SECRET=$(openssl rand -hex 32)" >> .env

# Cache config
php artisan config:cache
```

### Erreur : "iFrame blocked by CSP"

```bash
# Vérifier config
php artisan config:show xcsm

# Vérifier headers
curl -I http://localhost/xcsm-studio/1 | grep CSP

# Reconfigurer si besoin
php artisan vendor:publish --tag=config --force
```

---

## 📈 PERFORMANCE TUNING PRODUCTION

```bash
# PHP-FPM optimization
# /etc/php/8.3/fpm/pool.d/www.conf
pm = dynamic
pm.max_children = 128
pm.start_servers = 32
pm.min_spare_servers = 16
pm.max_spare_servers = 64

# MySQL optimization
# /etc/mysql/mysql.conf.d/mysqld.cnf
max_connections = 500
max_allowed_packet = 256M
innodb_buffer_pool_size = 4G

# Redis optimization
# /etc/redis/redis.conf
maxmemory 2gb
maxmemory-policy allkeys-lru

# Nginx caching
# /etc/nginx/conf.d/xcsm.conf
proxy_cache_path /var/cache/nginx levels=1:2 keys_zone=xcsm_cache:10m;
proxy_cache_valid 200 1h;
proxy_cache_use_stale error timeout updating http_500 http_502 http_503;
```

---

## 🎓 RESSOURCES

- [Laravel Deployment](https://laravel.com/docs/11.x/deployment)
- [Docker Best Practices](https://docs.docker.com/develop/dev-best-practices/)
- [Kubernetes](https://kubernetes.io/docs/concepts/)
- [SonarQube](https://docs.sonarqube.org/)
- [Health Checks](https://www.digitalocean.com/community/questions/how-to-set-up-health-checks)

