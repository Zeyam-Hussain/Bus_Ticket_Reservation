# Task 6 – Performance Testing Using JMeter

**Course:** SE3002 Software Quality Engineering, Assignment 3 (Task 6)
**Test date:** 29 November 2026

## 1. Test setup

| Item | Value |
|---|---|
| Tool | Apache JMeter 5.6.3 (non-GUI mode), Java 21 |
| Application | Bus Ticket Reservation, deployed **locally** with Docker (`http://localhost:8080`) |
| Endpoint | `GET /api/buses/getBuses.php` (public bus list, reads from PostgreSQL) |
| Test machine | Linux, 8 CPU cores, 7.7 GB RAM (JMeter and server on the same machine) |
| Test plan | [`BusTicket_LoadTest.jmx`](BusTicket_LoadTest.jmx) |
| Run script | [`run_jmeter.sh`](run_jmeter.sh) |
| Date | 29 Nov 2026 |

**Settings kept the same for both runs** (only the number of users changes):

| Setting | Value |
|---|---|
| Ramp-up period | 5 s |
| Loop count per user | 20 requests |
| Think time (Constant Timer) | 500 ms between requests |
| Connect / response timeout | 5 s / 10 s |
| Assertions | Response code = `200` and body contains `"status":"success"` |

| Configuration | Virtual users | Total requests |
|---|---|---|
| Run A | **5** | 5 × 20 = 100 |
| Run B | **20** | 20 × 20 = 400 |

Command used:
```bash
jmeter -n -t BusTicket_LoadTest.jmx -Jusers=5  -Jrampup=5 -Jloops=20 -l users_5/results.jtl  -e -o users_5/html-report
jmeter -n -t BusTicket_LoadTest.jmx -Jusers=20 -Jrampup=5 -Jloops=20 -l users_20/results.jtl -e -o users_20/html-report
```

## 2. Results

Source: the JMeter HTML dashboard (`statistics.json`) for each run.

| Metric | 5 users | 20 users | Change |
|---|---|---|---|
| Samples | 100 | 400 | ×4 |
| **Average response time** | **76.0 ms** | **98.5 ms** | +29.6 % |
| Median response time | 73 ms | 79 ms | +8.2 % |
| 90th percentile | 88 ms | 137.8 ms | +56.6 % |
| 95th percentile | 101.0 ms | 178.0 ms | +76.2 % |
| 99th percentile | 140.9 ms | 727.0 ms | ×5.2 |
| Min / Max | 33 / 141 ms | 23 / 1025 ms | max ×7.3 |
| **Throughput** | **6.73 req/s** | **24.49 req/s** | ×3.64 |
| Received data | 3.09 KB/s | 11.24 KB/s | ×3.64 |
| **Error rate** | **0.00 %** (0/100) | **0.00 %** (0/400) | no change |

Full results:
- 5 users: [HTML dashboard](results/users_5/html-report/index.html), raw data [`results.jtl`](results/users_5/results.jtl)
- 20 users: [HTML dashboard](results/users_20/html-report/index.html), raw data [`results.jtl`](results/users_20/results.jtl)

## 3. Performance comparison (short explanation)

- **Throughput grew almost in line with the load.** 4× more users gave 3.64× more requests per second (6.73 → 24.49 req/s). The server was not saturated: it kept up with the extra users instead of making them wait in a queue.
- **Average response time rose moderately** (76 → 98.5 ms, about +30 %). The **median** barely moved (73 → 79 ms), so a typical request was still about as fast. The higher average comes from a small number of slow requests.
- **Tail latency got much worse.** The 99th percentile went from 141 ms to 727 ms and the maximum from 141 ms to 1025 ms. The slowest requests happened in the first seconds, while all 20 users were starting (average 115 ms during ramp-up versus 94 ms afterwards). That points to short contention while the PHP/Apache workers and PostgreSQL connections were being opened for many users at the same time.
- **Error rate stayed at 0 %** in both runs. Every response returned `200` with `"status":"success"`.
- **Conclusion:** at 20 concurrent users the endpoint is stable and scales well. The first sign of stress is in the slowest 1–5 % of requests, not in errors or the typical response time. The next step would be testing 50 or 100 users to find where throughput stops growing.

## 4. Limitations

- JMeter and the server ran on the same laptop, so they shared CPU and memory. Results on a separate server would be cleaner.
- The `bus` table was empty during the test (each response was about 470 bytes), so the database work per request was small. With real data, response times would be higher.
- The workload was kept small (5 and 20 users, 500 ms think time) to fit the laptop's free memory (about 1.5 GB), as allowed by the task.
- The test ran only against the locally deployed application.
