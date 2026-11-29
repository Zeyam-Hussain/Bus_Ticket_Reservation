# Task 2 – Basic White-Box Testing

**Course:** SE3002 Software Quality Engineering, Assignment 3 (Task 2)
**Test date:** 29 November 2026

## 1. Selected function

**Function:** `relevant_history()`, file [`ai_service/rag_api.py`](../../../../ai_service/rag_api.py) (lines 52–67)
**Test file:** [`test_relevant_history_whitebox.py`](test_relevant_history_whitebox.py) (runnable copy in `ai_service/tests/`)

**What it does:** the support chatbot calls it before answering. When the customer writes a follow-up such as *"what about the fare?"*, it searches the chat history **backwards** for the latest user message that mentions a route or bus entity (Lahore, Karachi, bus, tomorrow, …). It returns that message, plus the assistant reply after it if there is one, so the AI knows what "the fare" refers to.

**Why this function:** it has **4 `if` decisions, a `for` loop**, and **3 compound conditions** (`A and B`). That makes it suitable for statement, branch, condition, MC/DC, loop and path coverage.

```python
52  def relevant_history(message: str, history: list["Turn"], intents: list[str] | None = None):
53      support_intents = {"booking", "route_search", "schedule", "payment", "pricing", "cancellation", "baggage", "other_support"}
54      if intents and not support_intents.intersection(intents):          # D1 = C1 and C2
55          return []
56
57      latest = message.lower()
58      if not _FOLLOW_UP_TERMS.search(latest):                            # D2 = C3
59          return []
60      for index in range(len(history) - 1, -1, -1):                      # D3 = C4 (loop)
61          turn = history[index]
62          if turn.role == "user" and _SUPPORT_ENTITIES.search(turn.content):   # D4 = C5 and C6
63              selected = [turn]
64              if index + 1 < len(history) and history[index + 1].role == "assistant":  # D5 = C7 and C8
65                  selected.append(history[index + 1])
66              return selected
67      return []
```

Regular expressions used by the function (lines 48–49):
- `_FOLLOW_UP_TERMS` = `\b(fare|fares|price|prices|cost|their|those|them|it|that|same|about|what about|aur|isko|inka)\b` (case-insensitive)
- `_SUPPORT_ENTITIES` = `\b(Karachi|Lahore|Islamabad|Peshawar|kal|aaj|tomorrow|today|bus|route)\b` (case-insensitive)

### Atomic conditions

| ID | Condition | Line | Decision |
|---|---|---|---|
| C1 | `intents` is truthy (not `None`, not empty) | 54 | D1 |
| C2 | `not support_intents.intersection(intents)` (no support intent) | 54 | D1 |
| C3 | `not _FOLLOW_UP_TERMS.search(latest)` (no follow-up word) | 58 | D2 |
| C4 | loop has another `index` to visit | 60 | D3 |
| C5 | `turn.role == "user"` | 62 | D4 |
| C6 | `_SUPPORT_ENTITIES.search(turn.content)` (mentions route/bus) | 62 | D4 |
| C7 | `index + 1 < len(history)` (a next turn exists) | 64 | D5 |
| C8 | `history[index + 1].role == "assistant"` | 64 | D5 |

## 2. Control Flow Graph (CFG)

### Nodes

| Node | Line(s) | Statement | Type |
|---|---|---|---|
| N1 | 53 | `support_intents = {...}` | entry / process |
| D1 | 54 | `if intents and not intersection` | decision |
| N2 | 55 | `return []` | exit |
| N3 | 57 | `latest = message.lower()` | process |
| D2 | 58 | `if not _FOLLOW_UP_TERMS.search` | decision |
| N4 | 59 | `return []` | exit |
| D3 | 60 | `for index in range(...)` | loop decision |
| N5 | 61 | `turn = history[index]` | process |
| D4 | 62 | `if role == user and entity match` | decision |
| N6 | 63 | `selected = [turn]` | process |
| D5 | 64 | `if next exists and next is assistant` | decision |
| N7 | 65 | `selected.append(...)` | process |
| N8 | 66 | `return selected` | exit |
| N9 | 67 | `return []` | exit |
| X | — | function end | exit node |

### Diagram

```mermaid
flowchart TD
    N1["N1: support_intents = {...}  (L53)"] --> D1{"D1: intents and<br/>not intersection?  (L54)"}
    D1 -- True --> N2["N2: return []  (L55)"]
    D1 -- False --> N3["N3: latest = message.lower()  (L57)"]
    N3 --> D2{"D2: no follow-up<br/>term?  (L58)"}
    D2 -- True --> N4["N4: return []  (L59)"]
    D2 -- False --> D3{"D3: for index<br/>more turns?  (L60)"}
    D3 -- True --> N5["N5: turn = history[index]  (L61)"]
    D3 -- False --> N9["N9: return []  (L67)"]
    N5 --> D4{"D4: role == user and<br/>entity match?  (L62)"}
    D4 -- False --> D3
    D4 -- True --> N6["N6: selected = [turn]  (L63)"]
    N6 --> D5{"D5: next exists and<br/>next is assistant?  (L64)"}
    D5 -- True --> N7["N7: selected.append(next)  (L65)"]
    D5 -- False --> N8["N8: return selected  (L66)"]
    N7 --> N8
    N2 --> X(("Exit"))
    N4 --> X
    N8 --> X
    N9 --> X
```

Text version (for printing):
```
        N1
        |
        D1 --T--> N2 ---------------------------+
        |F                                      |
        N3                                      |
        |                                       |
        D2 --T--> N4 ---------------------------+
        |F                                      |
  +---> D3 --F--> N9 ---------------------------+
  |     |T                                      |
  |     N5                                      |
  |     |                                       |
  +--F- D4                                      |
        |T                                      |
        N6                                      |
        |                                       |
        D5 --T--> N7 --+                        |
        |F             |                        |
        N8 <-----------+                        |
        |                                       v
        +-------------------------------------> X (Exit)
```

### Edges (E = 19)

| # | Edge | # | Edge | # | Edge | # | Edge |
|---|---|---|---|---|---|---|---|
| 1 | N1→D1 | 6 | D2→D3 (F) | 11 | D4→N6 (T) | 16 | N2→X |
| 2 | D1→N2 (T) | 7 | D3→N5 (T) | 12 | N6→D5 | 17 | N4→X |
| 3 | D1→N3 (F) | 8 | D3→N9 (F) | 13 | D5→N7 (T) | 18 | N8→X |
| 4 | N3→D2 | 9 | N5→D4 | 14 | D5→N8 (F) | 19 | N9→X |
| 5 | D2→N4 (T) | 10 | D4→D3 (F, loop back) | 15 | N7→N8 | | |

## 3. Cyclomatic complexity

| Method | Formula | Calculation | V(G) |
|---|---|---|---|
| Edges and nodes | V(G) = E − N + 2 | 19 − 15 + 2 | **6** |
| Predicate nodes | V(G) = P + 1 | 5 decisions (D1–D5) + 1 | **6** |
| Regions | closed regions + 1 outer region | 5 + 1 | **6** |

**Cyclomatic complexity V(G) = 6.** So at least **6 independent paths** are needed, and 6 test cases are the minimum for basis path coverage.

**Extended (condition-level) complexity:** counting each atomic condition (C1–C8) as its own predicate gives V = 8 + 1 = **9**. That is why the condition and MC/DC tests below add more cases on top of the 6 basis paths.

Risk level: 1–10 is "simple, low risk". The function is easy to test and maintain.

## 4. Independent execution paths (basis set)

| Path | Node sequence | New edge(s) introduced | Description |
|---|---|---|---|
| P1 | N1 → D1(T) → N2 → X | 2, 16 | Intent is not a support topic → `[]` |
| P2 | N1 → D1(F) → N3 → D2(T) → N4 → X | 3, 4, 5, 17 | No follow-up word → `[]` |
| P3 | N1 → D1(F) → N3 → D2(F) → D3(F) → N9 → X | 6, 8, 19 | Empty history, loop runs 0 times → `[]` |
| P4 | … D2(F) → D3(T) → N5 → D4(F) → D3(F) → N9 → X | 7, 9, 10 | History has no matching user turn → `[]` |
| P5 | … D3(T) → N5 → D4(T) → N6 → D5(F) → N8 → X | 11, 12, 14, 18 | Matching user turn is the last one → `[user]` |
| P6 | … D3(T) → N5 → D4(F) → D3(T) → N5 → D4(T) → N6 → D5(T) → N7 → N8 → X | 13, 15 | Matching user turn followed by assistant reply → `[user, assistant]` |

> **Infeasible path note:** the "short" form of P6 (D4 True on the *first* iteration, then D5 True) **cannot happen**. The loop starts at the last index, and at the last index `index + 1 < len(history)` (C7) is always False. So D5 can only be True after at least one earlier iteration where D4 was False. The feasible P6 above passes through D4(F) once first. This was confirmed by tracing TC-06.

## 5. Test cases

`FOLLOW_UP` = `"what about the fare?"` (contains the follow-up terms "what about" and "fare").
`user(x)` = `Turn(role="user", content=x)`, `bot(x)` = `Turn(role="assistant", content=x)`.

### 5.1 Basis path test cases (one per independent path)

| TC | Path | message | history | intents | Expected result | Actual |
|---|---|---|---|---|---|---|
| TC-01 | P1 | FOLLOW_UP | `[user("Lahore bus")]` | `["greeting"]` | `[]` | ✅ Pass |
| TC-02 | P2 | `"hello there"` | `[user("Lahore bus")]` | `None` | `[]` | ✅ Pass |
| TC-03 | P3 | FOLLOW_UP | `[]` | `None` | `[]` | ✅ Pass |
| TC-04 | P4 | FOLLOW_UP | `[bot("How can I help?")]` | `None` | `[]` | ✅ Pass |
| TC-05 | P5 | FOLLOW_UP | `[user("Karachi to Lahore bus kal")]` | `None` | `[user turn]` | ✅ Pass |
| TC-06 | P6 | FOLLOW_UP | `[user("Islamabad route tomorrow"), bot("Departs 9 AM.")]` | `None` | `[user turn, bot turn]` | ✅ Pass |

### 5.2 Extra cases for condition coverage and MC/DC

| TC | Target | message | history | intents | Expected result | Actual |
|---|---|---|---|---|---|---|
| TC-07 | C2 = False (a support intent is present) | FOLLOW_UP | `[user("Lahore bus")]` | `["booking","greeting"]` | `[user turn]` | ✅ Pass |
| TC-08 | C1 = False (empty list) | FOLLOW_UP | `[user("Lahore bus")]` | `[]` | `[user turn]` | ✅ Pass |
| TC-09 | C6 = False (user turn without an entity) | FOLLOW_UP | `[user("thanks a lot")]` | `None` | `[]` | ✅ Pass |
| TC-10 | C8 = False (next turn is a user turn) | FOLLOW_UP | `[user("Peshawar bus"), user("ok thanks")]` | `None` | `[first user turn]` | ✅ Pass |

### 5.3 Loop testing cases

`history` has at most 6 turns (Pydantic `max_length=6`), so n = 6.

| TC | Loop iterations | history | Expected result | Actual |
|---|---|---|---|---|
| TC-03 | 0 (skip loop) | `[]` | `[]` | ✅ Pass |
| TC-05 | 1 | 1 matching user turn | `[user]` | ✅ Pass |
| TC-11 | 2 | `[user("Lahore bus"), bot("Yes, 3 buses.")]`, message `"and their price?"` | `[user, bot]` | ✅ Pass |
| TC-12 | 4 (typical) | `[user Karachi, bot, user Lahore, bot, user ok, bot]` | latest match `[user Lahore, bot]` | ✅ Pass |
| TC-16 | 5 (n − 1) | `[user Lahore, bot, user ok, bot, user hi]` | `[user Lahore, bot]` | ✅ Pass |
| TC-13 | 6 (n, full scan, no match) | `[user hi, bot, user ok, bot, user thanks, bot]` | `[]` | ✅ Pass |

### 5.4 Boundary / edge cases

| TC | Target | Input | Expected result | Actual |
|---|---|---|---|---|
| TC-14 | Matching is case-insensitive | message `"WHAT ABOUT THE FARE"`, history `[user("LAHORE BUS")]` | `[user turn]` | ✅ Pass |
| TC-15 | Whole-word match only (`\b`) | history `[user("Lahori buses")]` | `[]` ("buses" ≠ "bus", "Lahori" ≠ "Lahore") | ✅ Pass |

**Result: 16 / 16 test cases passed.**

## 6. Coverage analysis

Coverage was measured with **coverage.py 7.17 (`--branch`)** while running the 16 tests. The atomic condition values were recorded by tracing each test.

### 6.1 Summary

| Coverage type | Covered | Total | % | Test cases used |
|---|---|---|---|---|
| **Statement coverage** | 14 | 14 | **100 %** | TC-01 – TC-06 |
| **Branch / decision coverage** | 10 | 10 | **100 %** | TC-01 – TC-06 |
| **Condition coverage** (each atomic condition T and F) | 16 | 16 | **100 %** | TC-01 – TC-10 |
| **Decision/condition coverage** | 26 | 26 | **100 %** | TC-01 – TC-10 |
| **MC/DC** | 6 | 6 | **100 %** | see 6.4 |
| **Multiple condition coverage** (feasible combinations) | 9 | 9 | **100 %** | see 6.5 |
| **Basis path coverage** | 6 | 6 | **100 %** | TC-01 – TC-06 |
| **Loop coverage** (0, 1, 2, typical, n−1, n) | 6 | 6 | **100 %** | see 5.3 |
| **Data-flow (all-defs / all-uses)** | 9 | 9 | **100 %** | see 6.6 |

### 6.2 Statement coverage

Executable statements: lines 53, 54, 55, 57, 58, 59, 60, 61, 62, 63, 64, 65, 66, 67 = **14**. All 14 ran (coverage.py: 0 missing lines inside the function).

| Line | 53 | 54 | 55 | 57 | 58 | 59 | 60 | 61 | 62 | 63 | 64 | 65 | 66 | 67 |
|---|---|---|---|---|---|---|---|---|---|---|---|---|---|---|
| First test that runs it | TC-01 | TC-01 | TC-01 | TC-02 | TC-02 | TC-02 | TC-03 | TC-04 | TC-04 | TC-05 | TC-05 | TC-06 | TC-05 | TC-03 |

> Statement coverage alone needs only 4 tests (TC-01, TC-02, TC-03, TC-06), but it would miss the D5-False branch. That is why branch coverage is stronger.

### 6.3 Branch (decision) coverage

| Decision | Line | True branch | False branch |
|---|---|---|---|
| D1 | 54 | 54→55: TC-01 | 54→57: TC-02 |
| D2 | 58 | 58→59: TC-02 | 58→60: TC-03 |
| D3 (loop) | 60 | 60→61: TC-04 | 60→67: TC-03 |
| D4 | 62 | 62→63: TC-05 | 62→60: TC-04 |
| D5 | 64 | 64→65: TC-06 | 64→66: TC-05 |

**10 / 10 branches = 100 %** (coverage.py: 0 partial branches inside the function).

### 6.4 Condition coverage and MC/DC

Values seen for each atomic condition, traced during the test run (`-` = not evaluated because of short-circuit):

| TC | C1 | C2 | C3 | C4 | C5 | C6 | C7 | C8 | D1 | D4 | D5 |
|---|---|---|---|---|---|---|---|---|---|---|---|
| TC-01 | T | T | - | - | - | - | - | - | **T** | - | - |
| TC-02 | F | - | T | - | - | - | - | - | F | - | - |
| TC-03 | F | - | F | F | - | - | - | - | F | - | - |
| TC-04 | F | - | F | T/F | F | - | - | - | F | F | - |
| TC-05 | F | - | F | T | T | T | F | - | F | **T** | F |
| TC-06 | F | - | F | T | F, T | T | T | T | F | F, **T** | **T** |
| TC-07 | T | **F** | F | T | T | T | F | - | F | T | F |
| TC-08 | **F** | - | F | T | T | T | F | - | F | T | F |
| TC-09 | F | - | F | T/F | T | **F** | - | - | F | F | - |
| TC-10 | F | - | F | T | T | F, T | T | **F** | F | F, T | F |

Every condition C1–C8 takes **both True and False** → 16 / 16 = **100 % condition coverage**.

**MC/DC pairs:** each condition is shown to change the decision on its own while the other condition stays fixed.

| Decision | Condition | Test pair | Values (A, B) → decision |
|---|---|---|---|
| D1 = C1 ∧ C2 | C1 | TC-01 vs TC-08 | (T,T) → T vs (F,–) → F |
| | C2 | TC-01 vs TC-07 | (T,T) → T vs (T,F) → F |
| D4 = C5 ∧ C6 | C5 | TC-05 vs TC-04 | (T,T) → T vs (F,–) → F |
| | C6 | TC-05 vs TC-09 | (T,T) → T vs (T,F) → F |
| D5 = C7 ∧ C8 | C7 | TC-06 vs TC-05 | (T,T) → T vs (F,–) → F |
| | C8 | TC-06 vs TC-10 | (T,T) → T vs (T,F) → F |

**6 / 6 conditions independently shown → 100 % MC/DC.**

### 6.5 Multiple condition coverage

Python's `and` short-circuits: when the left condition is False, the right one is never evaluated. So each `A and B` has 3 feasible combinations, not 4.

| Decision | (T,T) | (T,F) | (F,–) | Infeasible |
|---|---|---|---|---|
| D1 | TC-01 | TC-07 | TC-02 | (F,T), (F,F): C2 never evaluated |
| D4 | TC-05 | TC-09 | TC-04 | (F,T), (F,F): C6 never evaluated |
| D5 | TC-06 | TC-10 | TC-05 | (F,T), (F,F): evaluating C8 would raise `IndexError` |

**9 / 9 feasible combinations = 100 %.** The short-circuit in D5 is what stops an `IndexError` when the matching turn is the last one, and TC-05 proves it.

### 6.6 Data-flow coverage (def-use pairs)

| Variable | Defined (line) | Used (line) | Covered by |
|---|---|---|---|
| `support_intents` | 53 | 54 | TC-01 |
| `latest` | 57 | 58 | TC-02 |
| `index` | 60 | 61 | TC-04 |
| `index` | 60 | 64 | TC-05 |
| `index` | 60 | 65 | TC-06 |
| `turn` | 61 | 62 | TC-04 |
| `turn` | 61 | 63 | TC-05 |
| `selected` | 63 | 65 | TC-06 |
| `selected` | 63 / 65 | 66 | TC-05, TC-06 |

All 9 def-use pairs are exercised → **all-defs and all-uses coverage = 100 %**.

### 6.7 Path coverage

Because of the loop, the total number of possible paths depends on the history length (up to 6). Full path coverage is not practical, so **basis path coverage (6 / 6)** is used instead, together with loop testing (0, 1, 2, 4, 5, 6 iterations).

## 7. How to run

```bash
cd ai_service
python -m unittest tests.test_relevant_history_whitebox -v

# with coverage
pip install coverage fastapi==0.115.6 pydantic==2.10.4
coverage run --branch --include=rag_api.py -m unittest tests.test_relevant_history_whitebox
coverage report -m
```

Output (29 Nov 2026):
```
Ran 16 tests in 0.002s
OK
```
The test file replaces the heavy `rag` (embedding model + database) and `llm` modules with small stubs, because `relevant_history()` uses neither. So the tests need only `fastapi` and `pydantic`.
