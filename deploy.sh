#!/usr/bin/env bash
set -euo pipefail

# ==============================================================================
# Meja-O Production Auto-Deploy Script
# Usage: ./deploy.sh  (or: bash deploy.sh)
# ==============================================================================

APP_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
BRANCH="${1:-main}"
PHP_BIN="${PHP_BIN:-php}"
COMPOSER_BIN="${COMPOSER_BIN:-composer}"

cd "$APP_DIR"

# Colors for readable terminal output
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
RED='\033[0;31m'
CYAN='\033[0;36m'
NC='\033[0m'

log_step() { echo -e "\n${CYAN}==>${NC} ${1}"; }
log_ok()   { echo -e "${GREEN}[OK]${NC} ${1}"; }
log_warn() { echo -e "${YELLOW}[WARN]${NC} ${1}"; }
log_err()  { echo -e "${RED}[ERROR]${NC} ${1}"; }

MAINTENANCE_ENABLED=0

cleanup() {
    local exit_code=$?
    if [ "$MAINTENANCE_ENABLED" -eq 1 ]; then
        log_step "Bringing application back online..."
        "$PHP_BIN" artisan up || true
    fi
    if [ "$exit_code" -ne 0 ]; then
        log_err "Deployment failed with exit code ${exit_code}. App has been restored online."
    fi
    exit "$exit_code"
}
trap cleanup EXIT

echo -e "${CYAN}==================================================${NC}"
echo -e "${CYAN}  Meja-O Deployment Started ($(date '+%Y-%m-%d %H:%M:%S'))${NC}"
echo -e "${CYAN}  Directory : ${APP_DIR}${NC}"
echo -e "${CYAN}  Branch    : ${BRANCH}${NC}"
echo -e "${CYAN}==================================================${NC}"

# 0. Pre-flight checks
if [ ! -f "artisan" ]; then
    log_err "artisan file not found in ${APP_DIR}. Please run this script from the Laravel project root."
    exit 1
fi

if [ ! -f ".env" ]; then
    log_err ".env file is missing! Aborting deployment to prevent broken configuration."
    exit 1
fi

# 1. Enable brief maintenance mode (auto-reverted by trap even if an error occurs)
log_step "1/6 Putting application into maintenance mode..."
if "$PHP_BIN" artisan down --retry=15 --refresh=5 >/dev/null 2>&1; then
    MAINTENANCE_ENABLED=1
    log_ok "Maintenance mode enabled."
else
    log_warn "Could not enable maintenance mode (continuing anyway)."
fi

# 2. Pull latest code from GitHub
log_step "2/6 Pulling latest code from origin/${BRANCH}..."
git fetch origin "$BRANCH"
git pull --ff-only origin "$BRANCH"
CURRENT_COMMIT="$(git rev-parse --short HEAD)"
log_ok "Updated to commit ${CURRENT_COMMIT}."

# 3. Install/update Composer dependencies (production optimized)
log_step "3/6 Updating PHP dependencies (Composer)..."
if command -v "$COMPOSER_BIN" >/dev/null 2>&1; then
    "$COMPOSER_BIN" install --no-dev --optimize-autoloader --no-interaction --prefer-dist
    log_ok "Composer dependencies up to date."
else
    log_warn "Composer not found in PATH — skipping composer install."
fi

# 4. Run database migrations safely (does not delete existing data)
log_step "4/6 Running database migrations..."
"$PHP_BIN" artisan migrate --force
log_ok "Database migrations completed."

# 5. Clear stale caches and rebuild fresh production caches
log_step "5/6 Rebuilding Laravel caches..."
"$PHP_BIN" artisan optimize:clear
"$PHP_BIN" artisan config:cache
"$PHP_BIN" artisan route:cache
"$PHP_BIN" artisan view:cache
log_ok "Config, route, and Blade view caches rebuilt."

# 6. Ensure storage link & writable directories
log_step "6/6 Checking storage link and permissions..."
if [ ! -L "public/storage" ]; then
    "$PHP_BIN" artisan storage:link || log_warn "Could not create storage symlink."
fi
chmod -R ug+rwX storage bootstrap/cache 2>/dev/null || true
log_ok "Storage & cache permissions verified."

# Bring app back online explicitly before exit
log_step "Bringing application back online..."
"$PHP_BIN" artisan up || true
MAINTENANCE_ENABLED=0

echo -e "\n${GREEN}==================================================${NC}"
echo -e "${GREEN}  Deployment SUCCESS! (Commit: ${CURRENT_COMMIT})${NC}"
echo -e "${GREEN}  Finished at: $(date '+%Y-%m-%d %H:%M:%S')${NC}"
echo -e "${GREEN}==================================================${NC}"
