# Black-Box Testing Report: AllRide Bus Ticket Reservation

**Course:** SE3002 Software Quality Engineering, Assignment 3 (Task 1 and Task 3)
**Test date:** 28 November 2026
**Environment:** Ubuntu, Docker Compose (app and database only; AI service not started), Chrome, http://localhost:8080

## 1. Test Scenarios and Feature Justification

AllRide lets passengers register, log in, search buses, select seats, pay, view tickets and cancel bookings. Six features were chosen, one for each technique, because each has a property that suits that technique.

| ID | Scenario | Technique | Feature | Why this feature and technique |
|---|---|---|---|---|
| TS-01 | Passenger registration with valid and invalid emails | Equivalence Partitioning | Registration, email field | Registration is the entry point of every user. Emails fall into clear classes (valid new, wrong format, already registered), so one test per class covers the whole input space without testing every address. |
| TS-02 | Password length limit during registration | Boundary Value Analysis | Registration, password field | The rule "minimum 8 characters" is a numeric limit. Faults in such limits are usually off-by-one errors, so values just below, at and just above the limit (7, 8, 9) are tested. |
| TS-03 | Seat booking next to an occupied seat | Decision Table | Seat selection, gender rule | The system allows or blocks a seat depending on three conditions together (adjacent seat booked, same user, same gender). A decision table lists every combination so none is missed. |
| TS-04 | Booking status changes | State Transition | Booking life cycle | A booking moves through fixed states (Available, Locked, Pending, Confirmed, Cancelled). Valid and invalid transitions can be checked one by one. |
| TS-05 | Complete journey from login to ticket | Scenario-Based | Login to View Ticket | This is the main user flow. It checks that all features work together and not only on their own. |
| TS-06 | Expired card and repeated wrong logins | Error Guessing | Payment and login | Payment and login are the usual weak points of web applications. These cases are chosen from experience and do not follow a formal rule. |

Test emails are shown as `<tester>+name@gmail.com`. Users: User1 = `+user1`, User2 = `+user2`. Test bus: Islamabad to Peshawar, 29 Nov 2026, 17:00, Rs 1500 per seat.

## 2. Test Case Derivation

### 2.1 Equivalence Partitioning (registration email)

| Class | Partition | Type | Test case |
|---|---|---|---|
| EC1 | New email, correct format | Valid | TC-01 |
| EC2 | Wrong format (no @) | Invalid | TC-02 |
| EC3 | Already registered and verified | Invalid | TC-03 |

### 2.2 Boundary Value Analysis (password length, minimum 8)

| Position | Length | Value | Test case |
|---|---|---|---|
| Below minimum | 7 | Test@12 | TC-04 |
| At minimum | 8 | Test@123 | TC-05 |
| Above minimum | 9 | Test@1234 | TC-06 |

### 2.3 Decision Table (adjacent seat gender rule)

| Condition / Action | R1 | R2 | R3 | R4 |
|---|---|---|---|---|
| Adjacent seat booked? | No | Yes | Yes | Yes |
| Booked by same user? | - | Yes | No | No |
| Same gender? | - | No | Yes | No |
| **Booking allowed?** | Yes | Yes | Yes | No |
| Test case | TC-07 | TC-08 | TC-09 | TC-10 |

Source of the same-user exception: comment in `api/booking/book.php`.

### 2.4 State Transition (booking)

```mermaid
stateDiagram-v2
    [*] --> Available
    Available --> Locked: select seat
    Locked --> Available: unselect or 10 min expiry
    Locked --> Pending: Pay Now
    Pending --> Confirmed: payment completed
    Confirmed --> Cancelled: cancel
    Cancelled --> [*]
```

Transition table (valid and invalid transitions):

| From | Event | To | Valid? | Test case |
|---|---|---|---|---|
| Available | select seat | Locked | Yes | TC-11 |
| Locked | Pay Now, payment completed | Confirmed (via Pending) | Yes | TC-11 |
| Confirmed | cancel | Cancelled | Yes | TC-12 |
| Confirmed | another user selects the seat | Locked | No (must be blocked) | TC-13 |

### 2.5 Scenario-Based (end-to-end passenger journey, TS-05)

Scenario: a registered passenger finds a bus, books a seat, pays and views the ticket. This is the main flow of the system, so a break at any step makes it unusable.

- **Actor:** User1 (registered and verified).
- **Precondition:** Route Islamabad to Peshawar exists with a future departure and at least one free seat.
- **Main flow and checkpoints:**

| Step | Action | Checkpoint (expected) |
|---|---|---|
| 1 | Log in | Home page opens with the user logged in |
| 2 | Search source, destination, date | Matching bus is listed with price and free seats |
| 3 | Open seat screen, select a free seat | Seat is highlighted as selected |
| 4 | Choose gender for the seat | Gender is accepted, no restriction error |
| 5 | Pay Now, choose method, confirm | Payment succeeds, booking is created |
| 6 | Open My Bookings | New booking is listed as CONFIRMED |
| 7 | Click View Ticket | Ticket shows correct route, date, seat and amount |
| 8 | Check email | Booking confirmation email is received |

- **Alternative flows not run here:** wrong password at step 1 (covered by TC-16), card problems at step 5 (covered by TC-15), cancel after step 6 (covered by TC-12).
- **Derived test case:** TC-14 follows the main flow from step 1 to step 7 in one run. Pass means every checkpoint is met.

### 2.6 Error Guessing (TS-06)

No formal partition or table exists for these cases. They come from experience of where web applications commonly fail: payment forms that check only for empty fields, and login forms without protection against repeated guessing. Each guess targets a feature found in the source code or user interface.

| No. | Guess (what could go wrong) | Reason for the guess | Input | Expected | Test case |
|---|---|---|---|---|---|
| EG-1 | Payment form accepts a card that has already expired | Forms often check only that fields are filled, not that values are valid | Expiry `01/20`, dummy card data | Rejected with an expired card message | TC-15 |
| EG-2 | Login allows unlimited password guessing | Many applications forget to limit failed logins | 5 wrong passwords, then the correct one | 6th attempt blocked: "Too many failed attempts. Please wait 15 minutes." | TC-16 |

Other guesses considered but not run: SQL characters in the login email field, double click on Pay Now creating two bookings, and booking a bus after its departure time.

## 3. Task 3 — Test Execution

### 3.1 Execution Scope and Environment

Task 3 executes at least 12 test cases from Task 1. This report records 16 cases (TC-01 to TC-16), so every Task 1 technique is evidenced. Execution was performed on Ubuntu using Docker Compose, Chrome, and the application at `http://localhost:8080`. Pass means both the actual behavior and the stated expected behavior agree; Fail means the observed behavior exposes a defect.

Order of execution: TC-01 to TC-10, then TC-11, TC-13, TC-12 (TC-13 needs the booking from TC-11, and TC-12 cancels it), then TC-14, TC-15 and finally TC-16 (it locks the login for 15 minutes).

| ID | Technique | Precondition | Input / test data | Expected result | Actual result | Status |
|---|---|---|---|---|---|---|
| TC-01 | EP | Email not registered | Register with `<tester>+ep1@gmail.com` | OTP page opens, OTP email received | OTP page opened, OTP email received | Pass |
| TC-02 | EP | None | Register with `Test.gmail.com` (no @) | Blocked with invalid email message | "Please enter a valid email address." | Pass |
| TC-03 | EP | `<tester>+user1@gmail.com` is registered and verified | Register with `<tester>+user1@gmail.com` | "Email is already registered and verified." | "Email is already registered and verified." | Pass |
| TC-04 | BVA | Valid new email | Password `Test@12` (7 characters) | Blocked with password length message | "Password must be at least 8 characters and include uppercase, lowercase, number, and special character." | Pass |
| TC-05 | BVA | Valid new email | Password `Test@123` (8 characters) | OTP page opens | OTP page opened | Pass |
| TC-06 | BVA | Valid new email | Password `Test@1234` (9 characters) | OTP page opens | OTP page opened | Pass |
| TC-07 | Decision Table (R1) | Logged in as User2; seat 22 and its neighbours are free | Select seat 21 as Female | Booking succeeds | Booking succeeded | Pass |
| TC-08 | Decision Table (R2) | Logged in as User1; User1 has booked seat 7 as Male and paid (CONFIRMED in My Bookings) | In a new booking, select seat 8 (next to seat 7) as Female | Booking allowed (same user) | "Restricted Selection: Adjacent seat is booked by a male. You must select male for this seat." | **Fail (DEF-02)** |
| TC-09 | Decision Table (R3) | User1 has booked a Male seat next to seat 14; logged in as User2 | Select seat 14 as Male | Booking succeeds | Booking succeeded | Pass |
| TC-10 | Decision Table (R4) | User1 has booked seat 7 as Male; logged in as User2 | Select a seat next to seat 7 as Female | Blocked | "Restricted Selection: Adjacent seat is booked by a male. You must select male for this seat." | Pass |
| TC-11 | State Transition (valid) | Logged in as User1; seat 35 free | Select seat 35, pay | My Bookings shows CONFIRMED | Status CONFIRMED | Pass |
| TC-12 | State Transition (valid) | TC-11 booking is CONFIRMED | Click Cancel, then OK | Status becomes CANCELLED | "Server error. Please try again." Booking not cancelled | **Fail (DEF-01)** |
| TC-13 | State Transition (invalid) | Seat 35 is CONFIRMED for User1; logged in as User2 | Try to select seat 35 | Seat cannot be selected | Booked seat is not clickable | Pass |
| TC-14 | Scenario-Based | User1 registered; free seat available | Steps 1 to 7 of section 2.5 | All steps work and ticket details are correct | Main journey worked, but the boarding pass had overlapping/cut-off text (DEF-04) | **Fail (DEF-04)** |
| TC-15 | Error Guessing | Logged in; a free seat selected | Card payment, expiry `01/20`, card number `4242 4242 4242 4242`, other dummy data | Payment rejected with expired card message | Payment accepted with expired card date | **Fail (DEF-03)** |
| TC-16 | Error Guessing | User1 registered | 5 wrong passwords, then the correct password | 6th attempt blocked for 15 minutes | "Too many failed attempts. Please wait 15 minutes." | Pass |

## 4. Defect Reports

### DEF-01: Passenger cannot cancel a confirmed booking (High)

- **Test case:** TC-12
- **Steps:** Log in as passenger, book a seat and pay, open My Bookings, click Cancel, then OK.
- **Test data:** Booking #1, Islamabad to Peshawar, 2026-11-29 17:00, Seat 7, Rs 1500, Easypaisa.
- **Expected:** Booking status changes to Cancelled.
- **Actual:** Popup "Server error. Please try again."; status remains CONFIRMED.
- **Server log:** `SQLSTATE[23514]: Check violation ... "payment_transaction_status_check"`
- **Root cause:** `api/user/cancel_booking.php` sets the payment status to `refunded`, but the constraint in `database/schema.sql` allows only `pending`, `completed` and `failed`.

![DEF-01](screenshots/DEF-01.png)

### DEF-02: Own booking blocks an opposite-gender adjacent seat (Medium)

- **Test case:** TC-08
- **Steps:** Log in as User1, book seat 7 as Male and pay, search the same bus again, select seat 8 as Female.
- **Expected:** Seat 8 can be booked (same user or family).
- **Actual:** "Restricted Selection: Adjacent seat is booked by a male. You must select male for this seat."
- **Probable cause:** `SeatSelection.jsx` compares gender only and does not check who booked the adjacent seat.

The first picture shows that seat 7 belongs to the logged-in user. The second shows the error when the same user selects seat 8 as Female.

![DEF-02-a](screenshots/DEF-02-a.png)

![DEF-02](screenshots/DEF-02.png)

### DEF-03: Payment accepts an expired card date (Medium)

- **Test case:** TC-15
- **Steps:** Log in, select a free seat, choose Card payment, enter expiry `01/20` with other dummy card data, click Pay Now.
- **Expected:** Payment is rejected with an expired card message.
- **Actual:** Payment accepted with expired card date.
- **Probable cause:** `SeatSelection.jsx` only checks that the card fields are not empty; the expiry date is not validated.
- **Note:** Payment in this application is simulated, so no real money is involved. The payment-page evidence is shown below under TC-14/TC-15; the expired-date value was entered during execution and the subsequent acceptance established the defect.

### DEF-04: Boarding pass text is cut off and overlapping (Low)

- **Found during:** TC-14 (View Ticket)
- **Steps:** Open My Bookings and click View Ticket.
- **Expected:** All ticket text is readable and inside the ticket.
- **Actual:** The destination name is cut off, the plane icon covers the source name, and the seat number on the main part is hidden behind the barcode. The right-hand stub shows the details correctly.

![DEF-04](screenshots/DEF-04.png)

## 5. Summary

| Technique | Cases | Pass | Fail |
|---|---|---|---|
| Equivalence Partitioning | 3 | 3 | 0 |
| Boundary Value Analysis | 3 | 3 | 0 |
| Decision Table | 4 | 3 | 1 |
| State Transition | 3 | 2 | 1 |
| Scenario-Based | 1 | 0 | 1 |
| Error Guessing | 2 | 1 | 1 |
| **Total** | **16** | **12** | **4** |

Registration validation and login lockout behaved as expected in the cases run. The main journey is usable, but the boarding pass layout defect makes TC-14 fail its presentation requirement. Booking cancellation is broken (DEF-01), the seat screen does not apply the same-user exception (DEF-02), and an expired card date is accepted (DEF-03).

## 6. Evidence

Email addresses and visible passwords are blacked out. Files are in `screenshots/`.

## TC-02

![TC-02](screenshots/TC-02.png)

## TC-03

![TC-03](screenshots/TC-03.png)

## TC-10

![TC-10](screenshots/TC-10.png)

## TC-08 (DEF-02)

![DEF-02-a](screenshots/DEF-02-a.png)

![DEF-02](screenshots/DEF-02.png)

## TC-12 (DEF-01)

![DEF-01](screenshots/DEF-01.png)

## TC-14

![TC-14-1-home](screenshots/TC-14-1-home.png)

![TC-14-2-search](screenshots/TC-14-2-search.png)

![TC-14-3-seats](screenshots/TC-14-3-seats.png)

![TC-14-4-gender](screenshots/TC-14-4-gender.png)

![TC-14-5-payment](screenshots/TC-14-5-payment.png)

![TC-14-6-my-bookings](screenshots/TC-14-6-my-bookings.png)

![TC-14-7-ticket](screenshots/TC-14-7-ticket.png)

![TC-14-8-email](screenshots/TC-14-8-email.png)

## TC-15 (DEF-03 payment evidence)

![TC-14 payment page](screenshots/TC-14-5-payment.png)

## TC-16

![TC-16](screenshots/TC-16.png)

## Additional full-page evidence

The following screenshots capture complete pages rather than cropped browser regions:

![Task 3 home page](screenshots/TC-14-1-home-full.png)

![Task 3 registration page](screenshots/TC-01-register-page-full.png)

![Task 3 invalid email](screenshots/TC-02-invalid-email-full.png)

![Task 3 password boundary below minimum](screenshots/TC-04-password-7-full.png)

![Task 3 password boundary at minimum](screenshots/TC-05-password-8-full.png)

![Task 3 password boundary above minimum](screenshots/TC-06-password-9-full.png)

![Task 3 booking page](screenshots/TC-07-TC-09-TC-11-book-page-full.png)

![Task 3 seat-selection page](screenshots/TC-07-TC-09-seat-selection-full.png)

![Task 3 login page](screenshots/TC-login-page-full.png)

## Test data setup

![SETUP-route](screenshots/SETUP-route.png)
