#!/usr/bin/env bash
# Task 6: runs the same JMeter plan with 5 and 20 virtual users, then prints a comparison.
# Usage: ./run_jmeter.sh            (JMETER=/path/to/bin/jmeter HOST=localhost PORT=8080 to override)
set -euo pipefail
DIR="$(cd "$(dirname "$0")" && pwd)"
JMETER="${JMETER:-$(command -v jmeter || ls "$HOME"/tools/apache-jmeter-*/bin/jmeter 2>/dev/null | head -1)}"
[ -x "$JMETER" ] || { echo "JMeter not found. Set JMETER=/path/to/apache-jmeter/bin/jmeter"; exit 1; }
[ -n "${JAVA_HOME:-}" ] || { J=$(ls -d "$HOME"/tools/jdk-* 2>/dev/null | head -1); [ -n "$J" ] && export JAVA_HOME="$J" PATH="$J/bin:$PATH"; }
export HEAP="${HEAP:--Xms256m -Xmx512m}"   # small heap: laptop has limited free RAM
HOST="${HOST:-localhost}"; PORT="${PORT:-8080}"
RAMPUP=5; LOOPS=20                        # kept identical for both runs

curl -sf -m 5 -o /dev/null "http://$HOST:$PORT/api/buses/getBuses.php" || { echo "Server not reachable at $HOST:$PORT"; exit 1; }

for USERS in 5 20; do
  OUT="$DIR/results/users_$USERS"
  rm -rf "$OUT"; mkdir -p "$OUT"
  echo "=== Running $USERS users (ramp-up ${RAMPUP}s, $LOOPS loops each) ==="
  "$JMETER" -n -t "$DIR/BusTicket_LoadTest.jmx" \
    -Jusers=$USERS -Jrampup=$RAMPUP -Jloops=$LOOPS -Jhost="$HOST" -Jport="$PORT" \
    -l "$OUT/results.jtl" -j "$OUT/jmeter.log" -e -o "$OUT/html-report"
  sleep 5   # let the server settle between runs
done

echo; echo "=== Comparison ==="
python3 - "$DIR/results" <<'EOF'
import csv, sys, statistics as st
for u in (5, 20):
    rows = list(csv.DictReader(open(f"{sys.argv[1]}/users_{u}/results.jtl")))
    t = [int(r["elapsed"]) for r in rows]
    ts = [int(r["timeStamp"]) for r in rows]
    dur = (max(a + b for a, b in zip(ts, t)) - min(ts)) / 1000
    err = sum(r["success"] != "true" for r in rows)
    t.sort()
    print(f"{u:>2} users | samples {len(rows)} | avg {st.mean(t):.1f} ms | median {st.median(t):.0f} ms | "
          f"p90 {t[int(len(t)*0.9)-1]} ms | max {t[-1]} ms | throughput {len(rows)/dur:.2f} req/s | errors {err/len(rows)*100:.2f}%")
EOF
echo "HTML dashboards: $DIR/results/users_5/html-report/index.html and users_20/html-report/index.html"
