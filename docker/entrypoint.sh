#!/bin/bash
set -e

# ---------------------------------------------------------------------------
# PulseBoard Docker Entrypoint
# Handles both development (APP_ENV=local) and production modes.
# ---------------------------------------------------------------------------

echo "============================================="
echo " PulseBoard - Starting Environment"
echo " Mode: ${APP_ENV:-production}"
echo "============================================="

# ---- Default Octane workers (can be overridden via OCTANE_WORKERS env) -----
export OCTANE_WORKERS="${OCTANE_WORKERS:-4}"

# ---- Ensure storage and cache directories exist and are writable -----------
echo "[entrypoint] Setting directory permissions..."

mkdir -p /var/www/html/storage/app/public
mkdir -p /var/www/html/storage/framework/cache/data
mkdir -p /var/www/html/storage/framework/sessions
mkdir -p /var/www/html/storage/framework/testing
mkdir -p /var/www/html/storage/framework/views
mkdir -p /var/www/html/storage/logs
mkdir -p /var/www/html/bootstrap/cache

chmod -R 775 /var/www/html/storage
chmod -R 775 /var/www/html/bootstrap/cache

# ---- Development-only: install dependencies and build frontend -------------
frontend_build_is_stale() {
    local manifest="/var/www/html/public/build/manifest.json"

    if [ ! -f "$manifest" ]; then
        return 0
    fi

    if find \
        /var/www/html/resources/js \
        /var/www/html/resources/css \
        /var/www/html/public \
        /var/www/html/app \
        /var/www/html/bootstrap \
        /var/www/html/config \
        /var/www/html/database \
        /var/www/html/routes \
        /var/www/html/package.json \
        /var/www/html/package-lock.json \
        /var/www/html/tsconfig.json \
        /var/www/html/vite.config.ts \
        -newer "$manifest" \
        -print -quit | grep -q .; then
        return 0
    fi

    return 1
}

npm_dependencies_installed() {
    [ -x "/var/www/html/node_modules/.bin/tsc" ] && [ -x "/var/www/html/node_modules/.bin/vite" ]
}

if [ "${APP_ENV}" = "local" ] || [ "${APP_ENV}" = "development" ]; then
    if [ ! -d "/var/www/html/vendor" ] || [ ! -f "/var/www/html/vendor/autoload.php" ]; then
        echo "[entrypoint] Installing Composer dependencies..."
        composer install --no-interaction --prefer-dist --optimize-autoloader
    else
        echo "[entrypoint] Composer dependencies already installed."
    fi

    if ! npm_dependencies_installed; then
        echo "[entrypoint] Installing npm dependencies..."
        npm ci --no-audit --no-fund
        echo "[entrypoint] Building frontend assets..."
        npm run build
    elif frontend_build_is_stale; then
        echo "[entrypoint] Frontend sources changed; rebuilding assets..."
        npm run build
    else
        echo "[entrypoint] Node modules and frontend assets are current."
    fi
fi

# ---- Ensure .env file exists -------------------------------------------------
# Laravel requires a .env file for key generation and config caching.
# If no .env is mounted, create one from the current environment variables.
if [ ! -f "/var/www/html/.env" ]; then
    echo "[entrypoint] No .env file found, creating from environment..."
    env | grep -E '^(APP_|DB_|REDIS_|MAIL_|QUEUE_|CACHE_|SESSION_|BROADCAST_|LOG_|REVERB_|VITE_|OCTANE_|FILESYSTEM_|BCRYPT_|TRUSTED_)' \
        | sort > /var/www/html/.env
fi

# ---- Application key ---------------------------------------------------------
# APP_KEY encrypts sessions, GitLab/Figma tokens, webhook secrets and SAML
# certificates. A key generated here would live only in this container's .env
# and be lost when the container is recreated (e.g. on an image upgrade),
# leaving that data unreadable. So production refuses to start without one;
# development (where .env is the bind-mounted host file) generates it.
app_key_is_set() {
    # A real environment variable wins over .env. In .env, `APP_KEY=` followed
    # only by spaces or a comment (as in .env.example) counts as unset.
    [ -n "${APP_KEY:-}" ] || grep -qE "^APP_KEY=[\"']?[^[:space:]#\"']" /var/www/html/.env 2>/dev/null
}

if ! app_key_is_set; then
    if [ "${APP_ENV}" = "local" ] || [ "${APP_ENV}" = "development" ]; then
        echo "[entrypoint] Generating application key..."
        php artisan key:generate --force
    else
        echo "[entrypoint] ERROR: APP_KEY is not set." >&2
        echo "[entrypoint] Refusing to generate one inside the container: it would be lost when the" >&2
        echo "[entrypoint] container is recreated, making encrypted GitLab/Figma tokens, webhook" >&2
        echo "[entrypoint] secrets and SAML certificates unreadable. Generate a key once, add it to" >&2
        echo "[entrypoint] your .env as APP_KEY=base64:<key>, and keep it with your backups:" >&2
        echo "[entrypoint]   openssl rand -base64 32" >&2
        exit 1
    fi
fi

# ---- Passport keys (MCP OAuth sign-in) ---------------------------------------
# Only when MCP_OAUTH_ENABLED is on and the keys aren't supplied as
# PASSPORT_PRIVATE_KEY / PASSPORT_PUBLIC_KEY. They sign OAuth access tokens and
# live in storage (a volume in production), so they survive image upgrades;
# losing them only signs out connected MCP clients. Passport refuses keys that
# other users can read, and the chmod above loosens them, so tighten them on
# every start.
mcp_oauth_enabled() {
    case "${MCP_OAUTH_ENABLED:-}" in
        true|1) return 0 ;;
        "") grep -qE "^MCP_OAUTH_ENABLED=[\"']?(true|1)[\"']?[[:space:]]*(#.*)?$" /var/www/html/.env 2>/dev/null ;;
        *) return 1 ;;
    esac
}

if mcp_oauth_enabled && [ -z "${PASSPORT_PRIVATE_KEY:-}" ]; then
    if [ ! -f /var/www/html/storage/oauth-private.key ] || [ ! -f /var/www/html/storage/oauth-public.key ]; then
        echo "[entrypoint] Generating Passport keys for MCP OAuth sign-in..."
        php artisan passport:keys --force
    fi
    chmod 600 /var/www/html/storage/oauth-private.key /var/www/html/storage/oauth-public.key
fi

# ---- Wait for database and run migrations -----------------------------------
wait_for_db() {
    local max_attempts=30
    local attempt=1

    echo "[entrypoint] Waiting for database connection..."
    while [ $attempt -le $max_attempts ]; do
        if php artisan db:monitor --databases=mysql > /dev/null 2>&1 || \
           php -r "new PDO('mysql:host=${DB_HOST:-mysql};port=${DB_PORT:-3306};dbname=${DB_DATABASE:-pulseboard}', '${DB_USERNAME:-pulseboard}', '${DB_PASSWORD:-secret}');" 2>/dev/null; then
            echo "[entrypoint] Database is available."
            return 0
        fi
        echo "[entrypoint] Database not ready (attempt $attempt/$max_attempts). Retrying in 2s..."
        sleep 2
        attempt=$((attempt + 1))
    done

    echo "[entrypoint] WARNING: Could not connect to database after $max_attempts attempts."
    return 1
}

if wait_for_db; then
    echo "[entrypoint] Running database migrations..."
    php artisan migrate --force
else
    echo "[entrypoint] Skipping migrations (database unavailable)."
fi

# ---- Publish FrankenPHP worker if missing ------------------------------------
if [ ! -f "/var/www/html/public/frankenphp-worker.php" ]; then
    echo "[entrypoint] Publishing FrankenPHP worker..."
    php artisan octane:install --server=frankenphp --no-interaction
fi

# ---- Ensure FrankenPHP binary is available at the path Octane / worker mode expect ----
PROJECT_FRANKENPHP="/var/www/html/frankenphp"

if [ -x "$PROJECT_FRANKENPHP" ]; then
    echo "[entrypoint] Linking FrankenPHP binary into /usr/local/bin..."
    ln -sf "$PROJECT_FRANKENPHP" /usr/local/bin/frankenphp
elif ! command -v frankenphp >/dev/null 2>&1; then
    echo "[entrypoint] WARNING: No FrankenPHP binary found in the image or project root."
fi

# ---- Verify APP_KEY is set before caching ------------------------------------
if ! app_key_is_set; then
    echo "[entrypoint] ERROR: APP_KEY is still not set after key generation. Aborting." >&2
    exit 1
fi

# ---- Optimize for production ------------------------------------------------
if [ "${APP_ENV}" != "local" ] && [ "${APP_ENV}" != "development" ]; then
    echo "[entrypoint] Caching configuration for production..."
    php artisan config:cache
    php artisan route:cache
    php artisan view:cache
    php artisan event:cache
else
    echo "[entrypoint] Caching configuration..."
    php artisan config:cache
fi

# ---- Create storage symlink if missing ---------------------------------------
if [ ! -L "/var/www/html/public/storage" ]; then
    echo "[entrypoint] Creating storage symlink..."
    php artisan storage:link
fi

echo "============================================="
echo " PulseBoard - Environment Ready (FrankenPHP)"
echo " Workers: ${OCTANE_WORKERS}"
echo "============================================="

# ---- Start supervisord (Octane + Reverb + Queue + Scheduler) -----------------
exec /usr/bin/supervisord -c /etc/supervisor/conf.d/supervisord.conf
