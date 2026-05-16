#!/usr/bin/env bash
# =============================================================================
# XCSM Enricher Plugin — Script d'installation automatique
# =============================================================================
# Usage :
#   chmod +x scripts/install.sh
#   ./scripts/install.sh /chemin/vers/moodle-client
#
# Ce script :
#   1. Copie le plugin dans vendor/xcsm/ du projet hote
#   2. Ajoute le repository path dans composer.json
#   3. Execute composer require
#   4. Publie la config et les assets
#   5. Execute les migrations
#   6. Affiche les instructions de configuration .env
# =============================================================================

set -euo pipefail

# --- Couleurs ---
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
BLUE='\033[0;34m'
BOLD='\033[1m'
NC='\033[0m' # No Color

log_info()    { echo -e "${BLUE}[INFO]${NC} $1"; }
log_success() { echo -e "${GREEN}[OK]${NC} $1"; }
log_warn()    { echo -e "${YELLOW}[WARN]${NC} $1"; }
log_error()   { echo -e "${RED}[ERREUR]${NC} $1"; exit 1; }

# --- Verification des arguments ---
if [ -z "${1:-}" ]; then
    log_error "Usage: ./scripts/install.sh /chemin/vers/moodle-client"
fi

PLUGIN_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
HOST_DIR="$(realpath "$1")"

log_info "Plugin XCSM : ${PLUGIN_DIR}"
log_info "Application hote : ${HOST_DIR}"

# --- Verification que l'hote est un projet Laravel ---
if [ ! -f "${HOST_DIR}/artisan" ]; then
    log_error "Le dossier ${HOST_DIR} ne semble pas etre un projet Laravel (artisan introuvable)."
fi

if [ ! -f "${HOST_DIR}/composer.json" ]; then
    log_error "composer.json introuvable dans ${HOST_DIR}."
fi

echo ""
echo -e "${BOLD}========================================${NC}"
echo -e "${BOLD}  Installation XCSM Enricher Plugin${NC}"
echo -e "${BOLD}========================================${NC}"
echo ""

# --- Etape 1 : Verifier/installer PHP et Composer ---
log_info "Verification de PHP et Composer..."
command -v php  >/dev/null 2>&1 || log_error "PHP non installe."
command -v composer >/dev/null 2>&1 || log_error "Composer non installe."

PHP_VERSION=$(php -r "echo PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION;")
log_info "PHP version : ${PHP_VERSION}"

if php -r "exit(version_compare(PHP_VERSION, '8.1', '<') ? 1 : 0);"; then
    log_success "PHP ${PHP_VERSION} compatible (>= 8.1)"
else
    log_error "PHP >= 8.1 requis. Version actuelle : ${PHP_VERSION}"
fi

# --- Etape 2 : Ajouter le repository path dans composer.json ---
log_info "Configuration du repository Composer..."

cd "${HOST_DIR}"

# Verifier si le repository est deja configure
if grep -q '"xcsm/enricher-plugin"' composer.json; then
    log_warn "xcsm/enricher-plugin deja present dans composer.json. Mise a jour..."
    composer update xcsm/enricher-plugin --no-interaction
else
    # Ajouter le repository path pointant vers le plugin
    composer config repositories.xcsm-plugin path "${PLUGIN_DIR}" --no-interaction
    log_success "Repository path configure"

    # Installer le package
    log_info "Installation de xcsm/enricher-plugin via Composer..."
    composer require xcsm/enricher-plugin:* --no-interaction
    log_success "Package installe"
fi

# --- Etape 3 : Publier la configuration ---
log_info "Publication de la configuration XCSM..."
php artisan vendor:publish --tag=xcsm-config --force
log_success "config/xcsm.php publie"

# --- Etape 4 : Publier les assets ---
log_info "Publication des assets CSS/JS..."
php artisan vendor:publish --tag=xcsm-assets --force
log_success "public/vendor/xcsm/ publie"

# --- Etape 5 : Executer les migrations ---
log_info "Execution des migrations XCSM..."
php artisan migrate --force
log_success "Migrations executees (7 tables xcsm_*)"

# --- Etape 6 : Verification de la configuration .env ---
echo ""
echo -e "${BOLD}${YELLOW}Configuration requise dans .env :${NC}"
echo ""
echo "Ajoutez les variables suivantes dans le fichier .env de Moodle-Client :"
echo ""
cat << 'ENV'
# XCSM Enricher Plugin
XCSM_API_URL=https://xcsm.votredomaine.com/api/v1
XCSM_API_TOKEN=votre-token-jwt
XCSM_WEBHOOK_SECRET=$(openssl rand -hex 32)
XCSM_FRONTEND_URL=https://xcsm-frontend.votredomaine.com
XCSM_ALLOWED_ORIGINS=https://moodle.votredomaine.com
XCSM_QUEUE_NAME=xcsm
ENV
echo ""

# --- Etape 7 : Instructions post-installation ---
echo -e "${BOLD}${GREEN}Installation terminee !${NC}"
echo ""
echo -e "${BOLD}Prochaines etapes :${NC}"
echo ""
echo "  1. Configurer .env (voir ci-dessus)"
echo ""
echo "  2. Inclure le CSS dans votre layout :"
echo "     <link rel=\"stylesheet\" href=\"{{ asset('vendor/xcsm/css/xcsm.css') }}\">"
echo ""
echo "  3. Demarrer le worker Queue XCSM :"
echo "     php artisan queue:work --queue=xcsm --tries=5"
echo ""
echo "  4. Integrer le Lecteur Etudiant dans courses/show.blade.php :"
echo "     <x-xcsm::reader :cours=\"\$xcsmCours\" :user-id=\"auth()->id()\" .../>"
echo ""
echo "  5. Ajouter un lien vers le Studio Enseignant :"
echo "     <a href=\"{{ route('xcsm.studio.show', \$course->id) }}\">XCSM Studio</a>"
echo ""
echo "  6. Acceder au dashboard admin :"
echo "     https://moodle.votredomaine.com/xcsm/admin/dashboard"
echo ""
echo "  7. Lancer les tests :"
echo "     cd ${PLUGIN_DIR} && composer test"
echo ""
