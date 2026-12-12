#!/bin/sh
# Boot AvCo, then replace this shell with FrankenPHP so Render's stop signal reaches it.
set -eu

cd /app

php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache

# Neon free compute sleeps. The first connection often fails while it wakes up.
attempt=1
while [ "$attempt" -le 5 ]; do
    if php artisan migrate --force; then
        break
    fi
    if [ "$attempt" -eq 5 ]; then
        echo "Migrations failed after 5 attempts." >&2
        exit 1
    fi
    echo "Database not ready (attempt ${attempt}). Waiting for Neon to wake up." >&2
    attempt=$((attempt + 1))
    sleep 5
done

# Embeddings run inside this command, and only when GEMINI_API_KEY is set.
clause_count="$(XDG_CONFIG_HOME=/tmp php artisan tinker --execute 'echo (int) App\Models\Clause::query()->count();')" || exit 1
clause_count="$(printf '%s' "$clause_count" | tr -cd '0-9')"
if [ -z "$clause_count" ]; then
    echo "Could not count regulation clauses." >&2
    exit 1
fi
if [ "$clause_count" = "0" ]; then
    echo "Clauses table is empty. Ingesting regulations (text only)."
    php artisan avco:ingest-regulations --no-embed
else
    echo "Regulations already loaded (${clause_count} clauses)."
fi

# The seeder updates the four demo accounts and deletes then recreates the
# demo applications. Skip it once any user exists, so a restart does not
# wipe an in-progress demo. The container disk is ephemeral: see docs/DEPLOY.md.
if [ "${AVCO_SEED_DEMO:-false}" = "true" ]; then
    user_count="$(XDG_CONFIG_HOME=/tmp php artisan tinker --execute 'echo (int) App\Models\User::query()->count();')" || exit 1
    user_count="$(printf '%s' "$user_count" | tr -cd '0-9')"
    if [ -z "$user_count" ]; then
        echo "Could not count users." >&2
        exit 1
    fi
    if [ "$user_count" = "0" ]; then
        echo "No users yet. Seeding the demo."
        php artisan db:seed --force
    else
        echo "Users already exist (${user_count}). Skipping the demo seed."
    fi

    # Render wipes the disk on restart; DB rows remain. Redraw missing PNGs.
    php artisan avco:restore-demo-files
fi

if [ -n "${GEMINI_API_KEY:-}" ] && [ "${AVCO_AI_OFFLINE:-false}" != "true" ]; then
    echo "Starting background regulation embeddings."
    # Detached so it never delays FrankenPHP; it inherits the container's stdout/stderr,
    # so each retry and pause shows up in the Render logs. Bounded by --max-pauses.
    ( XDG_CONFIG_HOME=/tmp php artisan avco:ingest-regulations --embed-only || true ) 2>&1 &
fi

echo "Starting FrankenPHP on port ${PORT:-10000}."
exec frankenphp php-server --root public/ --listen ":${PORT:-10000}"
