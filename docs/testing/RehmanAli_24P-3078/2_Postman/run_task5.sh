#!/usr/bin/env bash
# Runs the Task 5 Postman collection and saves the execution results.
# Usage:  ./run_task5.sh                      (asks for admin email/password)
#         ADMIN_EMAIL=a@b.com ADMIN_PASSWORD='x' BASE_URL=http://localhost:8080 ./run_task5.sh
set -uo pipefail

DIR="$(cd "$(dirname "$0")" && pwd)"
COLLECTION="$DIR/Task5_BusReservation.postman_collection.json"
ENV_FILE="$DIR/Task5_Local.postman_environment.json"
BASE_URL="${BASE_URL:-http://localhost:8080}"
STAMP="$(date +%Y%m%d_%H%M%S)"
OUT="$DIR/results/$STAMP"

command -v postman >/dev/null || { echo "Postman CLI not found. Install: curl -o- https://dl-cli.pstmn.io/install/linux64.sh | sh"; exit 1; }
[ -f "$COLLECTION" ] || { echo "Collection not found: $COLLECTION"; exit 1; }

# Ask for credentials if not given as env vars
[ -n "${ADMIN_EMAIL:-}" ]    || read -rp "Admin email: " ADMIN_EMAIL
[ -n "${ADMIN_PASSWORD:-}" ] || { read -rsp "Admin password: " ADMIN_PASSWORD; echo; }

# Server must be up, otherwise every test fails
if ! curl -s -m 5 -o /dev/null "$BASE_URL/api/buses/getBuses.php"; then
  echo "Server not reachable at $BASE_URL. Start it first (e.g. docker compose up -d)."; exit 1
fi

mkdir -p "$OUT"
echo "Running Task 5 collection against $BASE_URL ..."
postman collection run "$COLLECTION" \
  -e "$ENV_FILE" \
  --env-var "baseUrl=$BASE_URL" \
  --env-var "adminEmail=$ADMIN_EMAIL" \
  --env-var "adminPassword=$ADMIN_PASSWORD" \
  --output "$OUT" \
  2>&1 | tee "$OUT/run_output.txt"
CODE=${PIPESTATUS[0]}

cp "$COLLECTION" "$OUT/"   # exported collection next to its results (deliverable)
echo
echo "Results saved in: $OUT"
echo "  - run_output.txt            (full console results, use for report/screenshot)"
echo "  - *.collection-run-*.yaml   (Postman run summary + executions)"
echo "  - Task5_BusReservation.postman_collection.json (exported collection)"
[ "$CODE" -eq 0 ] && echo "ALL TESTS PASSED" || echo "SOME TESTS FAILED (exit code $CODE)"
exit "$CODE"
