#!/usr/bin/env bash
#
# Query benchmark runner.
#
# Runs the whole `query-*` measurement suite (read, write, bulk, approval)
# against disposable copies of the 1k dataset and prints one table.
#
#   scripts/query-benchmark.sh              sync column + database-queue column
#   scripts/query-benchmark.sh --sync-only  suite defaults only (QUEUE_CONNECTION=sync)
#   scripts/query-benchmark.sh --fresh      rebuild the 1k template first
#   scripts/query-benchmark.sh --keep       leave the copies behind
#   scripts/query-benchmark.sh --prune      remove the bench containers/volume and exit
#
# The 1k template is the `query_baseline` database on the dev stack's pgsql.
# It is reused as a TEMPLATE for every run; `--fresh` drops and reseeds it with
# `QueryAuditSeeder` (AUDIT_TENANTS, default 1000), which takes a couple of
# minutes. Copies are created from it, so the template itself is never scored.
#
# `--prune` removes the disposable bench containers (default: lt-stress-app,
# lt-bench-app, lt-bench-pgsql and the lt-bench-pgdata volume; override with
# BENCH_PRUNE_CONTAINERS / BENCH_PRUNE_VOLUMES). lt-stress-app is the 1k app the
# HTTP matrix uses; the query suites do not need it, and this script never
# recreates it. The dev stack is never touched. Exits without measuring.
# Databases created by a normal run are already dropped on exit.
#
# Requires: docker, vendor/bin/pest, the `laravel-template-pgsql-1` container
# (override with PG_CONTAINER) and the `lt-stress-app` container, which is
# stopped for the duration so it does not hold connections to the template.
#
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT"

PG_CONTAINER="${PG_CONTAINER:-laravel-template-pgsql-1}"
PG_USER="${PG_USER:-laravel}"
PG_PASSWORD="${PG_PASSWORD:-secret}"
PG_HOST="${PG_HOST:-127.0.0.1}"
PG_PORT="${PG_PORT:-5432}"
TENANTS="${BENCH_TENANTS:-1000}"
TEMPLATE="${BENCH_TEMPLATE:-query_baseline}"
APP_CONTAINER="${BENCH_APP_CONTAINER:-lt-stress-app}"
PRUNE_CONTAINERS="${BENCH_PRUNE_CONTAINERS:-lt-stress-app lt-bench-app lt-bench-pgsql}"
PRUNE_VOLUMES="${BENCH_PRUNE_VOLUMES:-lt-bench-pgdata}"

FRESH=0
KEEP=0
SYNC_ONLY=0
PRUNE=0

for arg in "$@"; do
    case "$arg" in
        --fresh) FRESH=1 ;;
        --keep) KEEP=1 ;;
        --sync-only) SYNC_ONLY=1 ;;
        --prune) PRUNE=1 ;;
        -h | --help)
            sed -n '2,/^set -euo pipefail$/p' "$0" | sed '$d' | sed 's/^# \{0,1\}//'
            exit 0
            ;;
        *)
            echo "unknown option: $arg" >&2
            exit 2
            ;;
    esac
done

TMP_DIR="$(mktemp -d "${TMPDIR:-/tmp}/query-bench.XXXXXX")"
CREATED=()
APP_RUNNING=0

cleanup() {
    local status=$?

    if [[ "$KEEP" -eq 0 ]]; then
        for db in "${CREATED[@]:-}"; do
            [[ -n "$db" ]] && drop_db "$db" || true
        done
    fi

    if [[ "$APP_RUNNING" -eq 1 ]]; then
        docker start "$APP_CONTAINER" >/dev/null 2>&1 || true
    fi

    if [[ "$status" -eq 0 && "$KEEP" -eq 0 ]]; then
        rm -rf "$TMP_DIR"
    else
        echo "work files kept in $TMP_DIR" >&2
    fi
}
trap cleanup EXIT

say() { printf '%s\n' "$*" >&2; }

psql_super() {
    docker exec "$PG_CONTAINER" psql -U "$PG_USER" -d postgres -v ON_ERROR_STOP=1 "$@" >/dev/null
}

psql_db() {
    local db=$1
    shift
    docker exec "$PG_CONTAINER" psql -U "$PG_USER" -d "$db" -v ON_ERROR_STOP=1 "$@" >/dev/null
}

db_exists() {
    docker exec "$PG_CONTAINER" psql -U "$PG_USER" -d postgres -tAc \
        "select 1 from pg_database where datname = '$1'" | grep -qx 1
}

terminate_connections() {
    psql_super -c "SELECT pg_terminate_backend(pid) FROM pg_stat_activity WHERE datname = '$1' AND pid <> pg_backend_pid();"
}

assert_copy_name() {
    case "$1" in
        "${TEMPLATE}"_*) ;;
        *)
            echo "refusing to touch database [$1]: not a ${TEMPLATE}_* copy" >&2
            exit 1
            ;;
    esac
}

drop_db() {
    assert_copy_name "$1"
    terminate_connections "$1" || true
    psql_super -c "DROP DATABASE IF EXISTS \"$1\";" 2>/dev/null || true
}

# Copies belong to this script; a crash or an earlier --keep run may have left
# them behind, including the queue variants a later --sync-only run won't touch.
sweep_previous_copies() {
    local suffix db

    for suffix in read write bulk write_approval write_q bulk_q write_approval_q; do
        db="${TEMPLATE}_${suffix}"

        if db_exists "$db"; then
            say "dropping leftover $db"
            drop_db "$db"
        fi
    done
}

create_copy() {
    local db=$1

    assert_copy_name "$db"
    drop_db "$db"

    local attempt

    for attempt in 1 2 3; do
        if psql_super -c "CREATE DATABASE \"$db\" TEMPLATE \"$TEMPLATE\";" 2>/dev/null; then
            CREATED+=("$db")

            return
        fi

        say "  template is busy, retrying in ${attempt}s"
        terminate_connections "$TEMPLATE" || true
        sleep "$attempt"
    done

    say "could not copy $TEMPLATE into $db"
    exit 1
}

suite_db_name() {
    local suite=$1
    local queue=$2
    local slug

    case "$suite" in
        query-read) slug="read" ;;
        query-write) slug="write" ;;
        query-bulk) slug="bulk" ;;
        query-approval) slug="write_approval" ;;
        *)
            echo "unknown suite: $suite" >&2
            exit 1
            ;;
    esac

    if [[ "$queue" == "database" ]]; then
        printf '%s_%s_q' "$TEMPLATE" "$slug"
    else
        printf '%s_%s' "$TEMPLATE" "$slug"
    fi
}

# The create migrations own these indexes; this keeps a template that was built
# before they were migrated in line with a freshly migrated database. Rebuild
# the template with --fresh to drop the need for it.
apply_indexes() {
    local db=$1

    psql_db "$db" \
        -c "CREATE INDEX IF NOT EXISTS org_rel_org_type_idx ON organization_relationships (organization_id, type);" \
        -c "CREATE INDEX IF NOT EXISTS org_rel_org_type_finish_idx ON organization_relationships (organization_id, type, finish_date);" \
        -c "CREATE INDEX IF NOT EXISTS org_rel_org_type_start_idx ON organization_relationships (organization_id, type, start_date);" \
        -c "CREATE INDEX IF NOT EXISTS org_rel_stakeholder_type_type_idx ON organization_relationships (stakeholder_type, type, organization_id);" \
        -c "CREATE INDEX IF NOT EXISTS notifications_notifiable_created_idx ON notifications (notifiable_type, notifiable_id, created_at);" \
        -c "CREATE INDEX IF NOT EXISTS notifications_unread_idx ON notifications (notifiable_type, notifiable_id, read_at, created_at);" \
        -c "CREATE INDEX IF NOT EXISTS audit_logs_org_actor_idx ON audit_logs (organization_id, actor_id);" \
        -c "CREATE INDEX IF NOT EXISTS approval_requests_requester_status_idx ON approval_requests (requester_person_id, status);" \
        -c "CREATE EXTENSION IF NOT EXISTS pg_trgm;" \
        -c "CREATE INDEX IF NOT EXISTS people_name_trgm_idx ON people USING gin (name gin_trgm_ops);" \
        -c "CREATE INDEX IF NOT EXISTS organizations_name_trgm_idx ON organizations USING gin (name gin_trgm_ops);" \
        -c "ANALYZE;"
}

db_env() {
    local db=$1

    printf '%s' "DB_HOST=$PG_HOST DB_PORT=$PG_PORT DB_DATABASE=$db DB_USERNAME=$PG_USER DB_PASSWORD=$PG_PASSWORD"
}

migrate_and_seed() {
    local db=$1

    say "migrating $db"
    DB_HOST="$PG_HOST" DB_PORT="$PG_PORT" DB_DATABASE="$db" \
        DB_USERNAME="$PG_USER" DB_PASSWORD="$PG_PASSWORD" \
        php artisan migrate --force >/dev/null

    say "seeding $TENANTS tenants into $db (this takes a while)"
    DB_HOST="$PG_HOST" DB_PORT="$PG_PORT" DB_DATABASE="$db" \
        DB_USERNAME="$PG_USER" DB_PASSWORD="$PG_PASSWORD" AUDIT_TENANTS="$TENANTS" \
        php artisan db:seed --class=QueryAuditSeeder >/dev/null

    # apply_indexes "$db"
}

refresh_template() {
    say "rebuilding template $TEMPLATE"
    terminate_connections "$TEMPLATE" || true
    psql_super -c "DROP DATABASE IF EXISTS \"$TEMPLATE\";"
    psql_super -c "CREATE DATABASE \"$TEMPLATE\";"
    migrate_and_seed "$TEMPLATE"
}

prune_bench() {
    local container volume removed=0

    for container in $PRUNE_CONTAINERS; do
        if docker inspect "$container" >/dev/null 2>&1; then
            say "removing container $container"
            docker rm -f "$container" >/dev/null
            removed=1
        fi
    done

    for volume in $PRUNE_VOLUMES; do
        if docker volume inspect "$volume" >/dev/null 2>&1; then
            say "removing volume $volume"
            docker volume rm "$volume" >/dev/null || say "  could not remove $volume (still in use)"
            removed=1
        fi
    done

    if [[ "$removed" -eq 0 ]]; then
        say "nothing to prune"
    fi
}

run_group_into() {
    local group=$1
    local db=$2
    local queue=$3
    local target=$4
    local out="$TMP_DIR/${group}-${queue}.log"

    say "  ${group} (${db}, QUEUE_CONNECTION=${queue})"

    env \
        DB_HOST="$PG_HOST" DB_PORT="$PG_PORT" DB_DATABASE="$db" \
        DB_USERNAME="$PG_USER" DB_PASSWORD="$PG_PASSWORD" \
        QUEUE_CONNECTION="$queue" \
        vendor/bin/pest tests/Stress --group="$group" >"$out" 2>&1 || {
        say "  ${group} failed:"
        tail -30 "$out" >&2
        exit 1
    }

    awk -v group="$group" -v queue="$queue" '
        /^### / {
            line = $0
            sub(/^### /, "", line)
            count = split(line, part, /  +/)
            label = part[1]
            ms = part[2]
            q = part[3]
            gsub(/^ +| +$/, "", label)
            sub(/ ms$/, "", ms)
            sub(/ q$/, "", q)
            printf "%s\t%s\t%s\t%s\n", group, label, ms, q
        }
    ' "$out" >>"$target"
}

render_table() {
    local sync_file=$1
    local queue_file=$2
    local tenants=$3

    awk -F'\t' -v tenants="$tenants" '
        function record(key, ms, q, mode) {
            if (!(key in seen)) {
                seen[key] = 1
                order[++count] = key
            }

            if (mode == "sync") { s_ms[key] = ms; s_q[key] = q }
            else { q_ms[key] = ms; q_q[key] = q }
        }

        FNR == NR {
            record($1 SUBSEP $2, $3, $4, "sync")
            next
        }

        { record($1 SUBSEP $2, $3, $4, "queue") }

        END {
            group_width = length("GROUP")
            label_width = length("ACTION")

            for (i = 1; i <= count; i++) {
                split(order[i], key, SUBSEP)
                if (length(key[1]) > group_width) group_width = length(key[1])
                if (length(key[2]) > label_width) label_width = length(key[2])
            }

            line = sprintf("%-*s  %-*s  %-18s  %-18s", group_width, "GROUP", label_width, "ACTION", "SYNC (" tenants " tenants)", "QUEUE (" tenants " tenants)")
            print line
            print substr("--------------------------------------------------------------------------------------------------", 1, length(line))

            for (i = 1; i <= count; i++) {
                split(order[i], key, SUBSEP)

                sync = "-"
                if (order[i] in s_ms) sync = s_ms[order[i]] " ms / " s_q[order[i]] " q"

                queue = "-"
                if (order[i] in q_ms) queue = q_ms[order[i]] " ms / " q_q[order[i]] " q"

                printf "%-*s  %-*s  %-18s  %-18s\n", group_width, key[1], label_width, key[2], sync, queue
            }
        }
    ' "$sync_file" "$queue_file"
}

command -v docker >/dev/null || { say "docker is not installed"; exit 1; }

if [[ "$PRUNE" -eq 1 ]]; then
    prune_bench
    exit 0
fi

[[ -x vendor/bin/pest ]] || { say "vendor/bin/pest is missing; run composer install"; exit 1; }

docker inspect "$PG_CONTAINER" >/dev/null 2>&1 || {
    say "pgsql container [$PG_CONTAINER] is not running; start the dev stack first"
    exit 1
}

if docker ps --format '{{.Names}}' | grep -qx "$APP_CONTAINER"; then
    APP_RUNNING=1
    say "stopping $APP_CONTAINER so the template can be copied"
    docker stop "$APP_CONTAINER" >/dev/null
    sleep 1
fi

terminate_connections "$TEMPLATE" || true

say "clearing config cache"
php artisan config:clear >/dev/null

if [[ "$FRESH" -eq 1 ]] || ! db_exists "$TEMPLATE"; then
    refresh_template
else
    # Indexes live in the create migrations, which never re-run on a template
    # that predates them.
    apply_indexes "$TEMPLATE"
fi

TENANT_COUNT=$(docker exec "$PG_CONTAINER" psql -U "$PG_USER" -d "$TEMPLATE" -tAc \
    "select count(*) from organizations where is_tenant = true" 2>/dev/null || echo "?")

say "template $TEMPLATE: ${TENANT_COUNT} tenants"

sweep_previous_copies

: >"$TMP_DIR/sync.tsv"
: >"$TMP_DIR/queue.tsv"

SUITES=(query-read query-write query-bulk query-approval)

for group in "${SUITES[@]}"; do
    db="$(suite_db_name "$group" sync)"
    create_copy "$db"
    run_group_into "$group" "$db" sync "$TMP_DIR/sync.tsv"
done

if [[ "$SYNC_ONLY" -eq 0 ]]; then
    for group in query-write query-bulk query-approval; do
        db="$(suite_db_name "$group" database)"
        create_copy "$db"
        run_group_into "$group" "$db" database "$TMP_DIR/queue.tsv"
    done
fi

if [[ "$SYNC_ONLY" -eq 1 ]]; then
    : >"$TMP_DIR/queue.tsv"
fi

printf '\n'
printf 'branch %s · commit %s · %s\n' \
    "$(git rev-parse --abbrev-ref HEAD)" \
    "$(git rev-parse --short HEAD)" \
    "$(date '+%Y-%m-%d %H:%M')"
render_table "$TMP_DIR/sync.tsv" "$TMP_DIR/queue.tsv" "$TENANT_COUNT"
printf '\n'
