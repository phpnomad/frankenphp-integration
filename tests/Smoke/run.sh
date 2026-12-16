#!/bin/sh
# Smoke test: runs the tiny app in a real FrankenPHP worker and checks for leaks.
# Usage: tests/Smoke/run.sh worker|classic|negative [requests]
# Needs Docker, Python 3 and Composer on the host. Leaves no container behind.
set -e
MODE=${1:-worker}
N=${2:-4000}
PORT=${SMOKE_PORT:-8099}
NAME=fpw-frankenphp-integration-smoke
HERE=$(cd "$(dirname "$0")" && pwd)
REPO=$(cd "$HERE/../.." && pwd)
IMAGE=${SMOKE_IMAGE:-dunglas/frankenphp:1-php8.2-bookworm}

[ -d "$HERE/app/vendor" ] || (cd "$HERE/app" && composer update --no-interaction --quiet)

CADDYFILE=Caddyfile.worker
EXTRA=""
case "$MODE" in
  classic) CADDYFILE=Caddyfile.classic ;;
  negative) EXTRA="-e SMOKE_NEGATIVE=1" ;;
esac

docker rm -f -v "$NAME" >/dev/null 2>&1 || true
trap 'docker rm -f -v "$NAME" >/dev/null 2>&1 || true' EXIT
docker run -d --name "$NAME" --network host \
  -e SMOKE_PORT="$PORT" -e MAX_REQUESTS="${MAX_REQUESTS:-200}" $EXTRA \
  -v "$REPO:/repo:ro" \
  -v "$HERE/php.ini:/usr/local/etc/php/conf.d/zz-smoke.ini:ro" \
  "$IMAGE" frankenphp run --config "/repo/tests/Smoke/$CADDYFILE" --adapter caddyfile >/dev/null

i=0
until curl -fsS "http://127.0.0.1:$PORT/healthz" >/dev/null 2>&1; do
  i=$((i+1)); [ $i -gt 50 ] && { docker logs "$NAME"; exit 1; }
  sleep 0.2
done

set +e
python3 "$HERE/correctness.py" "$N" "$PORT" --max-count "${MAX_REQUESTS:-200}"
STATUS=$?
echo "--- worker log lines: $(docker logs "$NAME" 2>&1 | wc -l), smoke-logger criticals: $(docker logs "$NAME" 2>&1 | grep -c 'smoke-logger] critical'), PHP fatals: $(docker logs "$NAME" 2>&1 | grep -ci 'fatal')"
docker stats --no-stream --format 'memory {{.MemUsage}}' "$NAME"
exit $STATUS
