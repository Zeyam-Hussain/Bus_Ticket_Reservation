# Black-Box Testing Report: AllRide Bus Ticket Reservation

**Course:** SE3002 Software Quality Engineering, Assignment 3 (Task 1 and Task 3)
**Test date:** 28 November 2026
**Environment:** Ubuntu, Docker Compose (app and database only; AI service not started), Chrome, http://localhost:8080

Test emails are shown as `<tester>+name@gmail.com`.

## 1. Test Scenarios

| ID | Scenario | Technique | Why this feature |
|---|---|---|---|
| TS-01 | Passenger registration with valid and invalid emails | Equivalence Partitioning | Email inputs fall into clear valid and invalid classes |
| TS-02 | Password length limit during registration | Boundary Value Analysis | Password has a minimum length of 8 characters |
| TS-03 | Seat booking next to an occupied seat | Decision Table | Result depends on a combination of conditions |
| TS-04 | Booking status changes | State Transition | A booking moves through defined states |
| TS-05 | Complete journey from login to ticket | Scenario-Based | Main user flow of the system |
| TS-06 | Expired card and repeated wrong logins | Error Guessing | Common weak points in web applications |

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

## 3. Test Execution

| ID | Technique | Input / steps | Expected result | Actual result | Status |
|---|---|---|---|---|---|
| TC-01 | EP | Register with `<tester>+ep1@gmail.com` | OTP page opens, OTP email received | OTP page opened, OTP email received | Pass |
| TC-02 | EP | Register with `Test.gmail.com` | Blocked with invalid email message | "Please enter a valid email address." | Pass |
| TC-03 | EP | Register with verified `<tester>+user1@gmail.com` | "Email is already registered and verified." | "Email is already registered and verified." | Pass |
| TC-04 | BVA | Password `Test@12` | Blocked with password length message | "Password must be at least 8 characters and include uppercase, lowercase, number, and special character." | Pass |
| TC-05 | BVA | Password `Test@123` | OTP page opens | OTP page opened | Pass |
| TC-06 | BVA | Password `Test@1234` | OTP page opens | OTP page opened | Pass |
| TC-07 | Decision Table | User2 books seat 21 as Female, seat 22 empty | Booking succeeds | Booking succeeded | Pass |
| TC-08 | Decision Table | User1 books seat 31 Male, then in a new booking selects seat 32 Female | Booking allowed (same user) | "Restricted Selection: Adjacent seat is booked by a male. You must select male for this seat." | **Fail (DEF-02)** |
| TC-09 | Decision Table | User2 books seat 14 Male next to User1 Male | Booking succeeds | Booking succeeded | Pass |
| TC-10 | Decision Table | User2 selects Female next to another user's Male seat | Blocked | "Restricted Selection: Adjacent seat is booked by a male. You must select male for this seat." | Pass |
| TC-11 | State Transition | User1 books seat 35 and pays | Status CONFIRMED | Status CONFIRMED | Pass |
| TC-12 | State Transition | User1 cancels a confirmed booking | Status CANCELLED | "Server error. Please try again." Booking not cancelled | **Fail (DEF-01)** |
| TC-13 | State Transition | User2 tries to select booked seat 35 | Seat cannot be selected | Booked seat is not clickable | Pass |
| TC-14 | Scenario-Based | Login, search, select, pay, My Bookings, View Ticket | All steps work and ticket details are correct | All steps worked as expected | Pass |
| TC-15 | Error Guessing | Card payment with expired date `01/20`, dummy card data | Payment rejected with expired card message | Payment accepted with expired card date | **Fail (DEF-03)** |
| TC-16 | Error Guessing | 5 wrong passwords, then the correct password | Blocked for 15 minutes | "Too many failed attempts. Please wait 15 minutes." | Pass |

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
- **Steps:** Log in as User1, book seat 31 as Male and pay, search the same bus again, select seat 32 as Female.
- **Expected:** Seat 32 can be booked (same user or family).
- **Actual:** "Restricted Selection: Adjacent seat is booked by a male. You must select male for this seat."
- **Probable cause:** `SeatSelection.jsx` compares gender only and does not check who booked the adjacent seat.

![DEF-02](screenshots/DEF-02.png)

### DEF-03: Payment accepts an expired card date (Medium)

- **Test case:** TC-15
- **Steps:** Log in, select a free seat, choose Card payment, enter expiry `01/20` with other dummy card data, click Pay Now.
- **Expected:** Payment is rejected with an expired card message.
- **Actual:** Payment accepted with expired card date.
- **Probable cause:** `SeatSelection.jsx` only checks that the card fields are not empty; the expiry date is not validated.
- **Note:** Payment in this application is simulated, so no real money is involved.

![DEF-03](screenshots/DEF-03.png)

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
| Scenario-Based | 1 | 1 | 0 |
| Error Guessing | 2 | 1 | 1 |
| **Total** | **16** | **13** | **3** |

Registration validation and login lockout behaved as expected in the cases run. Booking cancellation is broken (DEF-01), the seat screen does not apply the same-user exception (DEF-02), an expired card date is accepted (DEF-03), and the boarding pass has a layout problem (DEF-04).

## 6. Evidence

Email addresses and visible passwords are blacked out.

### TC-02

![TC-02](screenshots/TC-02.png)


### TC-03

![TC-03](screenshots/TC-03.png)


### TC-10

![TC-10](screenshots/TC-10.png)


### TC-12

![DEF-01](screenshots/DEF-01.png)


### TC-14

![TC-14-1-home](screenshots/TC-14-1-home.png)

![TC-14-2-search](screenshots/TC-14-2-search.png)

![TC-14-3-seats](screenshots/TC-14-3-seats.png)

![TC-14-4-gender](screenshots/TC-14-4-gender.png)

![TC-14-5-payment](screenshots/TC-14-5-payment.png)

![TC-14-6-my-bookings](screenshots/TC-14-6-my-bookings.png)

![TC-14-7-ticket](screenshots/TC-14-7-ticket.png)

![TC-14-8-email](screenshots/TC-14-8-email.png)


### TC-16

![TC-16](screenshots/TC-16.png)


### Test data setup

![SETUP-route](screenshots/SETUP-route.png)

