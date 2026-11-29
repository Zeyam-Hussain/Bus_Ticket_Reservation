# Testing Summary: Rehman Ali

**Course:** SE3002 Software Quality Engineering, Assignment 3
**Tasks:** Task 2 (White-Box Testing), Task 5 (API Testing with Postman), Task 6 (Performance Testing with JMeter)
**Application:** AllRide Bus Ticket Reservation (PHP API + React frontend + PostgreSQL + Python AI service)
**Environment:** Ubuntu Linux, Docker Compose, deployed locally at `http://localhost:8080`
**Test date:** 29 November 2026

## Overview

| # | Task | Tool | What was tested | Test cases | Result |
|---|---|---|---|---|---|
| 1 | White-box testing | Python `unittest`, coverage.py | `relevant_history()` in `ai_service/rag_api.py` | 16 | ✅ 16 / 16 pass, 100 % coverage |
| 2 | API testing | Postman, Postman CLI | Auth + Bus Management APIs (GET, POST, PUT, DELETE) | 13 requests | ⚠️ Ready; final run needs an admin login |
| 3 | Performance testing | Apache JMeter 5.6.3 | `GET /api/buses/getBuses.php`, 5 vs 20 users | 2 runs, 500 requests | ✅ 0 % errors in both runs |

## Folder contents

```
RehmanAli/
├── SUMMARY.md                                   ← this file
├── 1_WhiteBox/
│   ├── whitebox-testing-report.md               ← function, CFG, V(G), paths, test cases, coverage
│   ├── test_relevant_history_whitebox.py        ← 16 test cases (code)
│   ├── test_run_output.txt                      ← test run + coverage output
│   └── coverage-html/index.html                 ← coverage.py HTML report
├── 2_Postman/
│   ├── postman-api-testing-report.md            ← test cases, requirements checklist
│   ├── Task5_BusReservation.postman_collection.json   ← exported collection (13 requests)
│   ├── Task5_Local.postman_environment.json     ← environment (baseUrl, admin login)
│   ├── run_task5.sh                             ← runs the collection and saves results
│   ├── BusTicket.postman_collection.json        ← extra: 147 requests, all 45 APIs
│   └── BusTicket.local.postman_environment.json
└── 3_JMeter/
    ├── jmeter-performance-report.md             ← setup, results, comparison
    ├── BusTicket_LoadTest.jmx                   ← JMeter test plan
    ├── run_jmeter.sh                            ← runs 5-user and 20-user tests
    └── results/
        ├── users_5/   results.jtl + html-report/index.html
        └── users_20/  results.jtl + html-report/index.html
```

---

## 1. White-Box Testing

Full report: [1_WhiteBox/whitebox-testing-report.md](1_WhiteBox/whitebox-testing-report.md)

**Selected function:** `relevant_history(message, history, intents)` in `ai_service/rag_api.py` (lines 52–67). When a customer asks a follow-up question such as *"what about the fare?"*, it searches the chat history backwards for the latest user message that mentions a route or bus, and returns it together with the assistant reply after it.

**Why it was chosen:** it has 4 `if` decisions, 1 `for` loop and 3 compound `and` conditions (8 atomic conditions in total).

### Control Flow Graph

```mermaid
flowchart TD
    N1["N1: support_intents (L53)"] --> D1{"D1: intents and<br/>not intersection? (L54)"}
    D1 -- T --> N2["N2: return [] (L55)"]
    D1 -- F --> N3["N3: latest = lower() (L57)"]
    N3 --> D2{"D2: no follow-up term? (L58)"}
    D2 -- T --> N4["N4: return [] (L59)"]
    D2 -- F --> D3{"D3: for: more turns? (L60)"}
    D3 -- T --> N5["N5: turn = history[index] (L61)"]
    D3 -- F --> N9["N9: return [] (L67)"]
    N5 --> D4{"D4: user and entity? (L62)"}
    D4 -- F --> D3
    D4 -- T --> N6["N6: selected = [turn] (L63)"]
    N6 --> D5{"D5: next exists and<br/>is assistant? (L64)"}
    D5 -- T --> N7["N7: append next (L65)"]
    D5 -- F --> N8["N8: return selected (L66)"]
    N7 --> N8
    N2 --> X(("Exit"))
    N4 --> X
    N8 --> X
    N9 --> X
```

### Cyclomatic complexity

| Method | Calculation | V(G) |
|---|---|---|
| E − N + 2 | 19 − 15 + 2 | **6** |
| P + 1 | 5 decisions + 1 | **6** |
| Regions | 5 closed + 1 outer | **6** |

### Independent paths

| Path | Route | Result |
|---|---|---|
| P1 | D1 True | `[]`, not a support topic |
| P2 | D1 False → D2 True | `[]`, no follow-up word |
| P3 | D2 False → D3 False (0 loop iterations) | `[]`, empty history |
| P4 | D3 True → D4 False → D3 False | `[]`, no matching user turn |
| P5 | D4 True → D5 False | `[user turn]` |
| P6 | D4 False → D4 True → D5 True | `[user turn, assistant turn]` |

The short form of P6 (match on the first iteration, then D5 True) is **infeasible**, because the loop starts at the last index, where no "next" turn exists.

### Test cases (16)

| TC | Purpose | Expected | Result |
|---|---|---|---|
| TC-01 – TC-06 | One per basis path P1–P6 | as in the path table | ✅ Pass |
| TC-07 – TC-10 | Each atomic condition True and False (MC/DC) | `[user turn]` / `[]` | ✅ Pass |
| TC-11 – TC-13, TC-16 | Loop: 2, 4, 6 (max) and 5 (max − 1) iterations | latest match or `[]` | ✅ Pass |
| TC-14 – TC-15 | Case-insensitive and whole-word matching | `[user turn]` / `[]` | ✅ Pass |

### Coverage

| Coverage type | Result |
|---|---|
| Statement | 14 / 14 = **100 %** |
| Branch / decision | 10 / 10 = **100 %** |
| Condition | 16 / 16 = **100 %** |
| Decision/condition | 26 / 26 = **100 %** |
| MC/DC | 6 / 6 = **100 %** |
| Multiple condition (feasible) | 9 / 9 = **100 %** |
| Basis path | 6 / 6 = **100 %** |
| Loop (0, 1, 2, typical, n−1, n) | 6 / 6 = **100 %** |
| Data-flow (all-uses) | 9 / 9 = **100 %** |

---

## 2. API Testing Using Postman

Full report: [2_Postman/postman-api-testing-report.md](2_Postman/postman-api-testing-report.md)

### Requests

| # | Method | Endpoint | Case | Expected status | Fields validated |
|---|---|---|---|---|---|
| 1 | POST | `/api/user/login.php` | Admin login | 200 | `access_token` (JWT), `refresh_token`, `expires_in`, `data.role`, `data.email` |
| 2 | POST | `/api/user/login.php` | ❌ Wrong password | 401 | `status = error`, `message`, no token |
| 3 | GET | `/api/admin/dashboard.php` | ❌ No token | 401 | `status = error`, `message` |
| 4 | GET | `/api/buses/getBuses.php` | List buses | 200 | `data` array, `total`, bus fields |
| 5 | POST | `/api/buses/create_bus.php` | Create bus | 201 | `message`, `bus_id` |
| 6 | POST | `/api/buses/create_bus.php` | ❌ Duplicate registration | 409 | `message` "already exists" |
| 7 | POST | `/api/buses/create_bus.php` | ❌ Missing fields | 400 | exact `message` |
| 8 | PUT | `/api/buses/update_bus.php` | Update bus | 200 | `message` |
| 9 | PUT | `/api/buses/update_bus.php` | ❌ No `bus_id` | 400 | `message` |
| 10 | GET | `/api/buses/getBuses.php` | Check the update | 200 | new `bus_type`, `total_capacity`, `registration_number` |
| 11 | DELETE | `/api/buses/delete_bus.php` | ❌ No `bus_id` | 400 | `message` |
| 12 | DELETE | `/api/buses/delete_bus.php` | Delete bus | 200 | `message` |
| 13 | GET | `/api/buses/getBuses.php` | Check the deletion | 200 | deleted `bus_id` is not listed |

The full body and test script for every request is in [section 5 of the Postman report](2_Postman/postman-api-testing-report.md#5-request-details-and-test-scripts).

### Requirement checklist

| Requirement | Status |
|---|---|
| At least 4 requests with different HTTP methods | ✅ 13 requests: GET ×4, POST ×5, PUT ×2, DELETE ×2 |
| At least one negative case | ✅ 6 negative cases |
| HTTP status-code assertions | ✅ every request |
| Validation of response fields | ✅ every request |
| Exported collection | ✅ `Task5_BusReservation.postman_collection.json` |
| Execution results | ⚠️ partial, see below |

### Execution status

Requests 2, 3 and 4 need no login. They were run against the local server and **all their assertions passed**, which confirms the expected status codes and fields match the real API. Requests 1 and 5–12 need a verified admin account, so the final results are still to be generated:

```bash
cd docs/testing/RehmanAli/2_Postman
ADMIN_EMAIL=<admin email> ADMIN_PASSWORD='<password>' ./run_task5.sh
```

---

## 3. Performance Testing Using JMeter

Full report: [3_JMeter/jmeter-performance-report.md](3_JMeter/jmeter-performance-report.md)

**Endpoint:** `GET /api/buses/getBuses.php`

**Settings kept the same in both runs:** ramp-up 5 s, 20 loops per user, 500 ms think time, assertions (status `200` and body contains `"status":"success"`).

| Metric | 5 users | 20 users | Change |
|---|---|---|---|
| Requests | 100 | 400 | ×4 |
| **Average response time** | **76.0 ms** | **98.5 ms** | +29.6 % |
| Median | 73 ms | 79 ms | +8.2 % |
| 90th percentile | 88 ms | 137.8 ms | +56.6 % |
| Max | 141 ms | 1025 ms | ×7.3 |
| **Throughput** | **6.73 req/s** | **24.49 req/s** | ×3.64 |
| **Error rate** | **0.00 %** | **0.00 %** | — |

**Performance comparison:**
- **Throughput:** 4× the users gave 3.64× the throughput. The server handled the extra load without queuing.
- **Response time:** the average rose about 30 %, but the median hardly changed (73 → 79 ms), so most requests stayed fast.
- **Slowest requests:** the requests of up to 1 second all happened in the first 3–4 seconds, while 20 users were starting at the same time. This was short contention for server workers and database connections.
- **Errors:** 0 % in both runs.
- **Conclusion:** the endpoint is stable at 20 concurrent users. The first sign of stress shows in the slowest few percent of requests.

HTML dashboards: [5 users](3_JMeter/results/users_5/html-report/index.html), [20 users](3_JMeter/results/users_20/html-report/index.html)

---

## Limitations

- **Postman:** the final full run is pending, because the local `.env` has no SMTP password, so a new admin account cannot get its OTP email.
- **JMeter:** JMeter and the server ran on the same laptop and shared CPU and memory. The `bus` table was empty, so responses were small (about 470 bytes). The workload was kept small to fit the laptop's free memory.
- **White-box:** the `rag` (embedding model + database) and `llm` modules were replaced with stubs, because `relevant_history()` does not use them.
