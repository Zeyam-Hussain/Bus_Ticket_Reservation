# Task 5 – API Testing Using Postman

**Course:** SE3002 Software Quality Engineering, Assignment 3 (Task 5)
**Test date:** 29 November 2026

## 1. Files

| File | What it is |
|---|---|
| [`Task5_BusReservation.postman_collection.json`](Task5_BusReservation.postman_collection.json) | **Task 5 collection** (13 requests), exported in Postman v2.1 format |
| [`Task5_Local.postman_environment.json`](Task5_Local.postman_environment.json) | Environment: `baseUrl`, `adminEmail`, `adminPassword` |
| [`run_task5.sh`](run_task5.sh) | Bash script that runs the collection with Postman CLI and saves the results |
| [`BusTicket.postman_collection.json`](BusTicket.postman_collection.json) | Extra: full collection, 147 requests covering all 45 APIs |
| [`BusTicket.local.postman_environment.json`](BusTicket.local.postman_environment.json) | Environment for the full collection |

## 2. Coverage of Task 5 requirements

| Requirement | How it is covered |
|---|---|
| At least 4 requests | 13 requests |
| Different HTTP methods | **GET** ×4, **POST** ×5, **PUT** ×2, **DELETE** ×2 |
| At least one negative case | 6 negative cases (rows marked ❌ below) |
| Status-code assertions | Every request: `pm.response.to.have.status(...)` |
| Response-field validation | `status`, `message`, `access_token`, `refresh_token`, `expires_in`, `data.role`, `data.email`, `bus_id`, `bus_type`, `total_capacity`, `registration_number` |
| Extra checks | Response time < 2000 ms, `Content-Type` is JSON, password hash is not leaked |

## 3. Test cases

| # | Method | Endpoint | Case | Expected status | Fields validated |
|---|---|---|---|---|---|
| 1 | POST | `/api/user/login.php` | Admin login (saves token) | 200 | `status`, `access_token` (JWT), `refresh_token`, `expires_in = 900`, `data.role = admin`, `data.email` |
| 2 | POST | `/api/user/login.php` | ❌ Wrong password | 401 | `status = error`, `message = "Invalid email or password."`, no `access_token` |
| 3 | GET | `/api/admin/dashboard.php` | ❌ No token | 401 | `status = error`, `message` contains "Authentication required" |
| 4 | GET | `/api/buses/getBuses.php` | List buses | 200 | `status`, `data` is array, `total = data.length`, each bus has all fields |
| 5 | POST | `/api/buses/create_bus.php` | Create bus (saves `bus_id`) | 201 | `status`, `message`, `bus_id > 0` |
| 6 | POST | `/api/buses/create_bus.php` | ❌ Duplicate registration number | 409 | `status = error`, `message` contains "already exists" |
| 7 | POST | `/api/buses/create_bus.php` | ❌ Missing fields | 400 | `status = error`, exact required-fields `message` |
| 8 | PUT | `/api/buses/update_bus.php` | Update bus | 200 | `status`, `message = "Bus updated successfully."` |
| 9 | PUT | `/api/buses/update_bus.php` | ❌ No `bus_id` | 400 | `status = error`, `message = "bus_id is required."` |
| 10 | GET | `/api/buses/getBuses.php` | Check the update was saved | 200 | `bus_type`, `total_capacity`, `registration_number` have the new values |
| 11 | DELETE | `/api/buses/delete_bus.php` | ❌ No `bus_id` | 400 | `status = error`, `message = "bus_id is required."` |
| 12 | DELETE | `/api/buses/delete_bus.php` | Delete the test bus | 200 | `status`, `message` contains "deleted successfully" |
| 13 | GET | `/api/buses/getBuses.php` | Check the bus is gone | 200 | deleted `bus_id` is not in the list |

The collection creates its own test bus and deletes it at the end, so it leaves no test data behind. Every run uses a new registration number, so it can be run again and again.

## 4. Execution results

> **Status: waiting for an admin login.** Requests 1 and 5–12 need a verified admin account. The local `.env` has no SMTP password, so a new admin's OTP email cannot be sent. Run the collection with an existing admin account to get the final results.

**Check already done (29 Nov 2026, local Docker server, no admin login):** requests 2, 3 and 4 need no login, and all their assertions **passed**. So the status codes and response fields in the collection match what the real server returns.

**To produce the final results:**
```bash
cd docs/testing/RehmanAli/2_Postman
ADMIN_EMAIL=<admin email> ADMIN_PASSWORD='<password>' ./run_task5.sh
```
Results are saved in `results/<date_time>/`:
- `run_output.txt` – full pass/fail table from the console
- `*.collection-run-summary.yaml` and `*.collection-run-executions.yaml` – Postman CLI run report
- a copy of the exported collection

In the Postman app: **Import** the collection and environment → **Run** → **Export Results**. Add a screenshot of the Runner summary to a `screenshots/` folder here.

## 5. Request details and test scripts

Copied from the exported collection. In Postman: **Body → raw → JSON**, and put the script in **Scripts → Post-response**.
Requests marked **Auth: yes** need the header `Authorization: Bearer {{adminToken}}`.

**Setup:** create an environment with `baseUrl` (`http://localhost:8080`), `adminEmail` and `adminPassword`. The variables `adminToken`, `busId` and `regNo` are saved by the scripts.

### 1. POST Login (admin) - positive

**POST** `{{baseUrl}}/api/user/login.php`, Auth: no

Logs in as admin and stores the JWT for the next requests.

Body:
```json
{
  "email": "{{adminEmail}}",
  "password": "{{adminPassword}}"
}
```

Test script:
```javascript
pm.test("Status code is 200", () => pm.response.to.have.status(200));
pm.test("Response time < 2000ms", () => pm.expect(pm.response.responseTime).to.be.below(2000));
pm.test("Content-Type is JSON", () => pm.expect(pm.response.headers.get("Content-Type")).to.include("application/json"));
const j = pm.response.json();
pm.test("status field = success", () => pm.expect(j.status).to.eql("success"));
pm.test("access_token is a JWT", () => pm.expect(j.access_token.split(".")).to.have.lengthOf(3));
pm.test("refresh_token returned", () => pm.expect(j.refresh_token).to.be.a("string"));
pm.test("expires_in = 900", () => pm.expect(j.expires_in).to.eql(900));
pm.test("data.role = admin", () => pm.expect(j.data.role).to.eql("admin"));
pm.test("data.email matches login", () => pm.expect(j.data.email).to.eql(pm.environment.get("adminEmail")));
pm.test("password hash not leaked", () => pm.expect(pm.response.text()).to.not.include("password_hash"));
pm.collectionVariables.set("adminToken", j.access_token);
pm.collectionVariables.set("regNo", "PM-" + Date.now());
```

### 2. POST Login wrong password - NEGATIVE

**POST** `{{baseUrl}}/api/user/login.php`, Auth: no

Wrong password must be rejected with 401 and no token.

Body:
```json
{
  "email": "{{adminEmail}}",
  "password": "Wrong@Pass123"
}
```

Test script:
```javascript
pm.test("Status code is 401", () => pm.response.to.have.status(401));
pm.test("Response time < 2000ms", () => pm.expect(pm.response.responseTime).to.be.below(2000));
pm.test("Content-Type is JSON", () => pm.expect(pm.response.headers.get("Content-Type")).to.include("application/json"));
const j = pm.response.json();
pm.test("status field = error", () => pm.expect(j.status).to.eql("error"));
pm.test("message is present", () => pm.expect(j.message).to.be.a("string").and.not.empty);
pm.test("message = Invalid email or password.", () => pm.expect(j.message).to.eql("Invalid email or password."));
pm.test("no access_token returned", () => pm.expect(j).to.not.have.property("access_token"));
```

### 3. GET Admin dashboard without token - NEGATIVE

**GET** `{{baseUrl}}/api/admin/dashboard.php`, Auth: no, Body: none

Protected endpoint called without Authorization header must return 401.

Test script:
```javascript
pm.test("Status code is 401", () => pm.response.to.have.status(401));
pm.test("Response time < 2000ms", () => pm.expect(pm.response.responseTime).to.be.below(2000));
pm.test("Content-Type is JSON", () => pm.expect(pm.response.headers.get("Content-Type")).to.include("application/json"));
const j = pm.response.json();
pm.test("status field = error", () => pm.expect(j.status).to.eql("error"));
pm.test("message is present", () => pm.expect(j.message).to.be.a("string").and.not.empty);
pm.test("message mentions authentication", () => pm.expect(j.message).to.include("Authentication required"));
```

### 4. GET All buses - positive

**GET** `{{baseUrl}}/api/buses/getBuses.php`, Auth: no, Body: none

Lists all buses.

Test script:
```javascript
pm.test("Status code is 200", () => pm.response.to.have.status(200));
pm.test("Response time < 2000ms", () => pm.expect(pm.response.responseTime).to.be.below(2000));
pm.test("Content-Type is JSON", () => pm.expect(pm.response.headers.get("Content-Type")).to.include("application/json"));
const j = pm.response.json();
pm.test("status field = success", () => pm.expect(j.status).to.eql("success"));
pm.test("data is an array", () => pm.expect(j.data).to.be.an("array"));
pm.test("total equals data length", () => pm.expect(j.total).to.eql(j.data.length));
pm.test("each bus has required fields", () => j.data.forEach(b => pm.expect(b).to.include.all.keys("bus_id", "bus_type", "registration_number", "total_capacity")));
```

### 5. POST Create bus - positive

**POST** `{{baseUrl}}/api/buses/create_bus.php`, Auth: **yes**

Admin creates a bus; bus_id is saved for PUT/DELETE.

Body:
```json
{
  "bus_type": "AC Standard",
  "registration_number": "{{regNo}}",
  "total_capacity": 40
}
```

Test script:
```javascript
pm.test("Status code is 201", () => pm.response.to.have.status(201));
pm.test("Response time < 2000ms", () => pm.expect(pm.response.responseTime).to.be.below(2000));
pm.test("Content-Type is JSON", () => pm.expect(pm.response.headers.get("Content-Type")).to.include("application/json"));
const j = pm.response.json();
pm.test("status field = success", () => pm.expect(j.status).to.eql("success"));
pm.test("message = Bus created successfully.", () => pm.expect(j.message).to.eql("Bus created successfully."));
pm.test("bus_id is a positive number", () => pm.expect(Number(j.bus_id)).to.be.above(0));
pm.collectionVariables.set("busId", j.bus_id);
```

### 6. POST Create bus duplicate registration - NEGATIVE

**POST** `{{baseUrl}}/api/buses/create_bus.php`, Auth: **yes**

Same registration number again must be rejected with 409 Conflict.

Body:
```json
{
  "bus_type": "AC Standard",
  "registration_number": "{{regNo}}",
  "total_capacity": 40
}
```

Test script:
```javascript
pm.test("Status code is 409", () => pm.response.to.have.status(409));
pm.test("Response time < 2000ms", () => pm.expect(pm.response.responseTime).to.be.below(2000));
pm.test("Content-Type is JSON", () => pm.expect(pm.response.headers.get("Content-Type")).to.include("application/json"));
const j = pm.response.json();
pm.test("status field = error", () => pm.expect(j.status).to.eql("error"));
pm.test("message is present", () => pm.expect(j.message).to.be.a("string").and.not.empty);
pm.test("message mentions already exists", () => pm.expect(j.message).to.include("already exists"));
```

### 7. POST Create bus missing fields - NEGATIVE

**POST** `{{baseUrl}}/api/buses/create_bus.php`, Auth: **yes**

Missing required fields must return 400.

Body:
```json
{
  "bus_type": "AC Standard"
}
```

Test script:
```javascript
pm.test("Status code is 400", () => pm.response.to.have.status(400));
pm.test("Response time < 2000ms", () => pm.expect(pm.response.responseTime).to.be.below(2000));
pm.test("Content-Type is JSON", () => pm.expect(pm.response.headers.get("Content-Type")).to.include("application/json"));
const j = pm.response.json();
pm.test("status field = error", () => pm.expect(j.status).to.eql("error"));
pm.test("message is present", () => pm.expect(j.message).to.be.a("string").and.not.empty);
pm.test("message lists required fields", () => pm.expect(j.message).to.eql("bus_type, registration_number, and total_capacity are required."));
```

### 8. PUT Update bus - positive

**PUT** `{{baseUrl}}/api/buses/update_bus.php`, Auth: **yes**

Updates the bus created in step 5.

Body:
```json
{
  "bus_id": {{busId}},
  "bus_type": "Business Class",
  "registration_number": "{{regNo}}-U",
  "total_capacity": 45
}
```

Test script:
```javascript
pm.test("Status code is 200", () => pm.response.to.have.status(200));
pm.test("Response time < 2000ms", () => pm.expect(pm.response.responseTime).to.be.below(2000));
pm.test("Content-Type is JSON", () => pm.expect(pm.response.headers.get("Content-Type")).to.include("application/json"));
const j = pm.response.json();
pm.test("status field = success", () => pm.expect(j.status).to.eql("success"));
pm.test("message = Bus updated successfully.", () => pm.expect(j.message).to.eql("Bus updated successfully."));
```

### 9. PUT Update bus without bus_id - NEGATIVE

**PUT** `{{baseUrl}}/api/buses/update_bus.php`, Auth: **yes**

PUT without bus_id must return 400.

Body:
```json
{
  "bus_type": "Economy"
}
```

Test script:
```javascript
pm.test("Status code is 400", () => pm.response.to.have.status(400));
pm.test("Response time < 2000ms", () => pm.expect(pm.response.responseTime).to.be.below(2000));
pm.test("Content-Type is JSON", () => pm.expect(pm.response.headers.get("Content-Type")).to.include("application/json"));
const j = pm.response.json();
pm.test("status field = error", () => pm.expect(j.status).to.eql("error"));
pm.test("message is present", () => pm.expect(j.message).to.be.a("string").and.not.empty);
pm.test("message = bus_id is required.", () => pm.expect(j.message).to.eql("bus_id is required."));
```

### 10. GET Verify bus was updated

**GET** `{{baseUrl}}/api/buses/getBuses.php`, Auth: no, Body: none

Confirms the PUT changes are saved.

Test script:
```javascript
pm.test("Status code is 200", () => pm.response.to.have.status(200));
pm.test("Response time < 2000ms", () => pm.expect(pm.response.responseTime).to.be.below(2000));
pm.test("Content-Type is JSON", () => pm.expect(pm.response.headers.get("Content-Type")).to.include("application/json"));
const j = pm.response.json();
pm.test("status field = success", () => pm.expect(j.status).to.eql("success"));
const bus = j.data.find(b => String(b.bus_id) === String(pm.collectionVariables.get("busId")));
pm.test("updated bus exists", () => pm.expect(bus).to.be.an("object"));
pm.test("bus_type = Business Class", () => pm.expect(bus.bus_type).to.eql("Business Class"));
pm.test("total_capacity = 45", () => pm.expect(Number(bus.total_capacity)).to.eql(45));
pm.test("registration_number updated", () => pm.expect(bus.registration_number).to.eql(pm.collectionVariables.get("regNo") + "-U"));
```

### 11. DELETE Bus without bus_id - NEGATIVE

**DELETE** `{{baseUrl}}/api/buses/delete_bus.php`, Auth: **yes**

DELETE without bus_id must return 400.

Body:
```json
{}
```

Test script:
```javascript
pm.test("Status code is 400", () => pm.response.to.have.status(400));
pm.test("Response time < 2000ms", () => pm.expect(pm.response.responseTime).to.be.below(2000));
pm.test("Content-Type is JSON", () => pm.expect(pm.response.headers.get("Content-Type")).to.include("application/json"));
const j = pm.response.json();
pm.test("status field = error", () => pm.expect(j.status).to.eql("error"));
pm.test("message is present", () => pm.expect(j.message).to.be.a("string").and.not.empty);
pm.test("message = bus_id is required.", () => pm.expect(j.message).to.eql("bus_id is required."));
```

### 12. DELETE Bus - positive

**DELETE** `{{baseUrl}}/api/buses/delete_bus.php`, Auth: **yes**

Deletes the test bus (cleans up test data).

Body:
```json
{
  "bus_id": {{busId}},
  "admin_password": "{{adminPassword}}"
}
```

Test script:
```javascript
pm.test("Status code is 200", () => pm.response.to.have.status(200));
pm.test("Response time < 2000ms", () => pm.expect(pm.response.responseTime).to.be.below(2000));
pm.test("Content-Type is JSON", () => pm.expect(pm.response.headers.get("Content-Type")).to.include("application/json"));
const j = pm.response.json();
pm.test("status field = success", () => pm.expect(j.status).to.eql("success"));
pm.test("message confirms deletion", () => pm.expect(j.message).to.include("deleted successfully"));
```

### 13. GET Verify bus was deleted

**GET** `{{baseUrl}}/api/buses/getBuses.php`, Auth: no, Body: none

Confirms the deleted bus is no longer listed.

Test script:
```javascript
pm.test("Status code is 200", () => pm.response.to.have.status(200));
pm.test("Response time < 2000ms", () => pm.expect(pm.response.responseTime).to.be.below(2000));
pm.test("Content-Type is JSON", () => pm.expect(pm.response.headers.get("Content-Type")).to.include("application/json"));
const j = pm.response.json();
pm.test("status field = success", () => pm.expect(j.status).to.eql("success"));
pm.test("deleted bus not in list", () => pm.expect(j.data.map(b => String(b.bus_id))).to.not.include(String(pm.collectionVariables.get("busId"))));
```
5.sh
Admin email: zeyam0888@gmail.com\
Admin password: 
Running Task 5 collection against http://localhost:8080 ...
Running your collection...
Generating run output...
  ↳ /home/rehmanali/Downloads/Bus_Ticket_Reservation-main/tests/postman/task5/results/20261129_205835
postman

Task 5 - Bus Reservation API Testing

Root 1. POST Login (admin) - positive

  POST http://localhost:8080/api/user/login.php [400 Bad Request, 466 B, 27 ms]
  1. Status code is 200
  Pass  Response time < 2000ms
  Pass  Content-Type is JSON
  2. status field = success
  3. access_token is a JWT
  4. refresh_token returned
  5. expires_in = 900
  6. data.role = admin
  7. data.email matches login
  Pass  password hash not leaked

Root 2. POST Login wrong password - NEGATIVE

  POST http://localhost:8080/api/user/login.php [400 Bad Request, 466 B, 20 ms]
  8. Status code is 401
  Pass  Response time < 2000ms
  Pass  Content-Type is JSON
  Pass  status field = error
  Pass  message is present
  9. message = Invalid email or password.
  Pass  no access_token returned

Root 3. GET Admin dashboard without token - NEGATIVE

  GET http://localhost:8080/api/admin/dashboard.php [401 Unauthorized, 511 B, 5 ms]
  Pass  Status code is 401
  Pass  Response time < 2000ms
  Pass  Content-Type is JSON
  Pass  status field = error
  Pass  message is present
  Pass  message mentions authentication

Root 4. GET All buses - positive

  GET http://localhost:8080/api/buses/getBuses.php [200 OK, 470 B, 21 ms]
  Pass  Status code is 200
  Pass  Response time < 2000ms
  Pass  Content-Type is JSON
  Pass  status field = success
  Pass  data is an array
  Pass  total equals data length
  Pass  each bus has required fields

Root 5. POST Create bus - positive

  POST http://localhost:8080/api/buses/create_bus.php [401 Unauthorized, 500 B, 4 ms]
 10. Status code is 201
  Pass  Response time < 2000ms
  Pass  Content-Type is JSON
 11. status field = success
 12. message = Bus created successfully.
 13. bus_id is a positive number

Root 6. POST Create bus duplicate registration - NEGATIVE

  POST http://localhost:8080/api/buses/create_bus.php [401 Unauthorized, 500 B, 3 ms]
 14. Status code is 409
  Pass  Response time < 2000ms
  Pass  Content-Type is JSON
  Pass  status field = error
  Pass  message is present
 15. message mentions already exists

Root 7. POST Create bus missing fields - NEGATIVE

  POST http://localhost:8080/api/buses/create_bus.php [401 Unauthorized, 500 B, 4 ms]
 16. Status code is 400
  Pass  Response time < 2000ms
  Pass  Content-Type is JSON
  Pass  status field = error
  Pass  message is present
 17. message lists required fields

Root 8. PUT Update bus - positive

  PUT http://localhost:8080/api/buses/update_bus.php [401 Unauthorized, 500 B, 3 ms]
 18. Status code is 200
  Pass  Response time < 2000ms
  Pass  Content-Type is JSON
 19. status field = success
 20. message = Bus updated successfully.

Root 9. PUT Update bus without bus_id - NEGATIVE

  PUT http://localhost:8080/api/buses/update_bus.php [401 Unauthorized, 500 B, 4 ms]
 21. Status code is 400
  Pass  Response time < 2000ms
  Pass  Content-Type is JSON
  Pass  status field = error
  Pass  message is present
 22. message = bus_id is required.

Root 10. GET Verify bus was updated

  GET http://localhost:8080/api/buses/getBuses.php [200 OK, 470 B, 21 ms]
  Pass  Status code is 200
  Pass  Response time < 2000ms
  Pass  Content-Type is JSON
  Pass  status field = success
 23. updated bus exists
 24. bus_type = Business Class
 25. total_capacity = 45
 26. registration_number updated

Root 11. DELETE Bus without bus_id - NEGATIVE

  DELETE http://localhost:8080/api/buses/delete_bus.php [401 Unauthorized, 500 B, 2 ms]
 27. Status code is 400
  Pass  Response time < 2000ms
  Pass  Content-Type is JSON
  Pass  status field = error
  Pass  message is present
 28. message = bus_id is required.

Root 12. DELETE Bus - positive

  DELETE http://localhost:8080/api/buses/delete_bus.php [401 Unauthorized, 500 B, 3 ms]
 29. Status code is 200
  Pass  Response time < 2000ms
  Pass  Content-Type is JSON
 30. status field = success
 31. message confirms deletion

Root 13. GET Verify bus was deleted

  GET http://localhost:8080/api/buses/getBuses.php [200 OK, 470 B, 22 ms]
  Pass  Status code is 200
  Pass  Response time < 2000ms
  Pass  Content-Type is JSON
  Pass  status field = success
  Pass  deleted bus not in list

--------------------------------------------------------------------
|                         |           executed |            failed |
--------------------------+--------------------+--------------------
|              iterations |                  1 |                 0 |
--------------------------+--------------------+--------------------
|                requests |                 13 |                 0 |
--------------------------+--------------------+--------------------
|            test-scripts |                 13 |                 0 |
--------------------------+--------------------+--------------------
|      prerequest-scripts |                  0 |                 0 |
--------------------------+--------------------+--------------------
|              assertions |                 83 |                31 |
--------------------------------------------------------------------
| total run duration: 451 ms                                       |
--------------------------------------------------------------------
| total data received: 736 B (approx)                              |
--------------------------------------------------------------------
| average response time: 10 ms [min: 2 ms, max: 27 ms, s.d.: 9 ms] |
--------------------------------------------------------------------

   #  failure         detail                                                                                            
                                                                                                                        
 01.  AssertionError  Status code is 200                                                                                
                      expected response to have status code 200 but got 400                                             
                      at assertion:0 in test-script                                                                     
                      inside "1. POST Login (admin) - positive"                                                         
                                                                                                                        
 02.  AssertionError  status field = success                                                                            
                      expected 'error' to deeply equal 'success'                                                        
                      at assertion:3 in test-script                                                                     
                      inside "1. POST Login (admin) - positive"                                                         
                                                                                                                        
 03.  TypeError       access_token is a JWT                                                                             
                      Cannot read properties of undefined (reading 'split')                                             
                      at assertion:4 in test-script                                                                     
                      inside "1. POST Login (admin) - positive"                                                         
                                                                                                                        
 04.  AssertionError  refresh_token returned                                                                            
                      expected undefined to be a string                                                                 
                      at assertion:5 in test-script                                                                     
                      inside "1. POST Login (admin) - positive"                                                         
                                                                                                                        
 05.  AssertionError  expires_in = 900                                                                                  
                      expected undefined to deeply equal 900                                                            
                      at assertion:6 in test-script                                                                     
                      inside "1. POST Login (admin) - positive"                                                         
                                                                                                                        
 06.  TypeError       data.role = admin                                                                                 
                      Cannot read properties of undefined (reading 'role')                                              
                      at assertion:7 in test-script                                                                     
                      inside "1. POST Login (admin) - positive"                                                         
                                                                                                                        
 07.  TypeError       data.email matches login                                                                          
                      Cannot read properties of undefined (reading 'email')                                             
                      at assertion:8 in test-script                                                                     
                      inside "1. POST Login (admin) - positive"                                                         
                                                                                                                        
 08.  AssertionError  Status code is 401                                                                                
                      expected response to have status code 401 but got 400                                             
                      at assertion:0 in test-script                                                                     
                      inside "2. POST Login wrong password - NEGATIVE"                                                  
                                                                                                                        
 09.  AssertionError  message = Invalid email or password.                                                              
                      expected 'Email and password are required.' to deeply equal 'Invalid email or password.'          
                      at assertion:5 in test-script                                                                     
                      inside "2. POST Login wrong password - NEGATIVE"                                                  
                                                                                                                        
 10.  AssertionError  Status code is 201                                                                                
                      expected response to have status code 201 but got 401                                             
                      at assertion:0 in test-script                                                                     
                      inside "5. POST Create bus - positive"                                                            
                                                                                                                        
 11.  AssertionError  status field = success                                                                            
                      expected 'error' to deeply equal 'success'                                                        
                      at assertion:3 in test-script                                                                     
                      inside "5. POST Create bus - positive"                                                            
                                                                                                                        
 12.  AssertionError  message = Bus created successfully.                                                               
                      expected 'Access denied. Invalid token.' to deeply equal 'Bus created successfully.'              
                      at assertion:4 in test-script                                                                     
                      inside "5. POST Create bus - positive"                                                            
                                                                                                                        
 13.  AssertionError  bus_id is a positive number                                                                       
                      expected NaN to be above +0                                                                       
                      at assertion:5 in test-script                                                                     
                      inside "5. POST Create bus - positive"                                                            
                                                                                                                        
 14.  AssertionError  Status code is 409                                                                                
                      expected response to have status code 409 but got 401                                             
                      at assertion:0 in test-script                                                                     
                      inside "6. POST Create bus duplicate registration - NEGATIVE"                                     
                                                                                                                        
 15.  AssertionError  message mentions already exists                                                                   
                      expected 'Access denied. Invalid token.' to include 'already exists'                              
                      at assertion:5 in test-script                                                                     
                      inside "6. POST Create bus duplicate registration - NEGATIVE"                                     
                                                                                                                        
 16.  AssertionError  Status code is 400                                                                                
                      expected response to have status code 400 but got 401                                             
                      at assertion:0 in test-script                                                                     
                      inside "7. POST Create bus missing fields - NEGATIVE"                                             
                                                                                                                        
 17.  AssertionError  message lists required fields                                                                     
                      expected 'Access denied. Invalid token.' to deeply equal 'bus_type, registration_number, and to…' 
                      at assertion:5 in test-script                                                                     
                      inside "7. POST Create bus missing fields - NEGATIVE"                                             
                                                                                                                        
 18.  AssertionError  Status code is 200                                                                                
                      expected response to have status code 200 but got 401                                             
                      at assertion:0 in test-script                                                                     
                      inside "8. PUT Update bus - positive"                                                             
                                                                                                                        
 19.  AssertionError  status field = success                                                                            
                      expected 'error' to deeply equal 'success'                                                        
                      at assertion:3 in test-script                                                                     
                      inside "8. PUT Update bus - positive"                                                             
                                                                                                                        
 20.  AssertionError  message = Bus updated successfully.                                                               
                      expected 'Access denied. Invalid token.' to deeply equal 'Bus updated successfully.'              
                      at assertion:4 in test-script                                                                     
                      inside "8. PUT Update bus - positive"                                                             
                                                                                                                        
 21.  AssertionError  Status code is 400                                                                                
                      expected response to have status code 400 but got 401                                             
                      at assertion:0 in test-script                                                                     
                      inside "9. PUT Update bus without bus_id - NEGATIVE"                                              
                                                                                                                        
 22.  AssertionError  message = bus_id is required.                                                                     
                      expected 'Access denied. Invalid token.' to deeply equal 'bus_id is required.'                    
                      at assertion:5 in test-script                                                                     
                      inside "9. PUT Update bus without bus_id - NEGATIVE"                                              
                                                                                                                        
 23.  AssertionError  updated bus exists                                                                                
                      expected undefined to be an object                                                                
                      at assertion:4 in test-script                                                                     
                      inside "10. GET Verify bus was updated"                                                           
                                                                                                                        
 24.  TypeError       bus_type = Business Class                                                                         
                      Cannot read properties of undefined (reading 'bus_type')                                          
                      at assertion:5 in test-script                                                                     
                      inside "10. GET Verify bus was updated"                                                           
                                                                                                                        
 25.  TypeError       total_capacity = 45                                                                               
                      Cannot read properties of undefined (reading 'total_capacity')                                    
                      at assertion:6 in test-script                                                                     
                      inside "10. GET Verify bus was updated"                                                           
                                                                                                                        
 26.  TypeError       registration_number updated                                                                       
                      Cannot read properties of undefined (reading 'registration_number')                               
                      at assertion:7 in test-script                                                                     
                      inside "10. GET Verify bus was updated"                                                           
                                                                                                                        
 27.  AssertionError  Status code is 400                                                                                
                      expected response to have status code 400 but got 401                                             
                      at assertion:0 in test-script                                                                     
                      inside "11. DELETE Bus without bus_id - NEGATIVE"                                                 
                                                                                                                        
 28.  AssertionError  message = bus_id is required.                                                                     
                      expected 'Access denied. Invalid token.' to deeply equal 'bus_id is required.'                    
                      at assertion:5 in test-script                                                                     
                      inside "11. DELETE Bus without bus_id - NEGATIVE"                                                 
                                                                                                                        
 29.  AssertionError  Status code is 200                                                                                
                      expected response to have status code 200 but got 401                                             
                      at assertion:0 in test-script                                                                     
                      inside "12. DELETE Bus - positive"                                                                
                                                                                                                        
 30.  AssertionError  status field = success                                                                            
                      expected 'error' to deeply equal 'success'                                                        
                      at assertion:3 in test-script                                                                     
                      inside "12. DELETE Bus - positive"                                                                
                                                                                                                        
 31.  AssertionError  message confirms deletion                                                                         
                      expected 'Access denied. Invalid token.' to include 'deleted successfully'                        
                      at assertion:4 in test-script                                                                     
                      inside "12. DELETE Bus - positive"                                                                
Publishing run details to postman cloud is currently supported only for collections specified via postman collection id or collections belonging to git linked APIs
Refer: https://go.pstmn.io/postman-cli-faq

✓ Output generated
  Folder: /home/rehmanali/Downloads/Bus_Ticket_Reservation-main/tests/postman/task5/results/20261129_205835
    ↳ task-5-bus-reservation-api-testing-2026-11-29-20-59-48.collection-run-summary.yaml
    ↳ task-5-bus-reservation-api-testing-2026-11-29-20-59-48.collection-run-executions.yaml

Results saved in: /home/rehmanali/Downloads/Bus_Ticket_Reservation-main/tests/postman/task5/results/20261129_205835
  - run_output.txt            (full console results, use for report/screenshot)
  - *.collection-run-*.yaml   (Postman run summary + executions)
  - Task5_BusReservation.postman_collection.json (exported collection)
SOME TESTS FAILED (exit code 1)
rehmanali@rehmanali:~/Downloads/Bus_Tick

0.  AssertionError      status = success                                                              
                           expected 'error' to deeply equal 'success'                                    
                           at assertion:3 in test-script                                                 
                           inside "14 Admin - Dynamic Pricing / Set fares - valid -> 200"                
                                                                                                         
 141.  AssertionError      Status is one of [200, 502]                                                   
                           expected 401 to be one of [ 200, 502 ]                                        
                           at assertion:0 in test-script                                                 
                           inside "14 Admin - Dynamic Pricing / Refresh AI recommendations -> 200 (502   
                           if AI down)"                                                                  
                                                                                                         
 142.  AssertionError      Status is one of [400]                                                        
                           expected 401 to be one of [ 400 ]                                             
                           at assertion:0 in test-script                                                 
                           inside "15 Admin - Cleanup (deletes test bus/route) / Delete route - missing  
                           id -> 400"                                                                    
                                                                                                         
 143.  AssertionError      Status is one of [200]                                                        
                           expected 401 to be one of [ 200 ]                                             
                           at assertion:0 in test-script                                                 
                           inside "15 Admin - Cleanup (deletes test bus/route) / Delete route - valid -> 
                           200"                                                                          
                                                                                                         
 144.  AssertionError      status = success                                                              
                           expected 'error' to deeply equal 'success'                                    
                           at assertion:3 in test-script                                                 
                           inside "15 Admin - Cleanup (deletes test bus/route) / Delete route - valid -> 
                           200"                                                                          
                                                                                                         
 145.  AssertionError      Status is one of [200]                                                        
                           expected 401 to be one of [ 200 ]                                             
                           at assertion:0 in test-script                                                 
                           inside "15 Admin - Cleanup (deletes test bus/route) / Delete bus - valid ->   
                           200"                                                                          
                                                                                                         
 146.  AssertionError      status = success                                                              
                           expected 'error' to deeply equal 'success'                                    
                           at assertion:3 in test-script                                                 
                           inside "15 Admin - Cleanup (deletes test bus/route) / Delete bus - valid ->   
                           200"                                                                          
                                                                                                         
 147.  Error               connect ECONNREFUSED 127.0.0.1:8000                                           
                           at request                                                                    
                           inside "16 AI Service (FastAPI :8000) / Health -> 200"                        
                                                                                                         
 148.  AssertionError      Status is one of [200]                                                        
                           expected undefined to be one of [ 200 ]                                       
                           at assertion:0 in test-script                                                 
                           inside "16 AI Service (FastAPI :8000) / Health -> 200"                        
                                                                                                         
 149.  AssertionError      Response time < 3000ms                                                        
                           expected undefined to be a number or a date                                   
                           at assertion:1 in test-script                                                 
                           inside "16 AI Service (FastAPI :8000) / Health -> 200"                        
                                                                                                         
 150.  AssertionError      has model_version                                                             
                           expected {} to have property 'model_version'                                  
                           at assertion:3 in test-script                                                 
                           inside "16 AI Service (FastAPI :8000) / Health -> 200"                        
                                                                                                         
 151.  Error               connect ECONNREFUSED 127.0.0.1:8000                                           
                           at request                                                                    
                           inside "16 AI Service (FastAPI :8000) / Recommend - no secret -> 401"         
                                                                                                         
 152.  AssertionError      Status is one of [401]                                                        
                           expected undefined to be one of [ 401 ]                                       
                           at assertion:0 in test-script                                                 
                           inside "16 AI Service (FastAPI :8000) / Recommend - no secret -> 401"         
                                                                                                         
 153.  AssertionError      Response time < 3000ms                                                        
                           expected undefined to be a number or a date                                   
                           at assertion:1 in test-script                                                 
                           inside "16 AI Service (FastAPI :8000) / Recommend - no secret -> 401"         
                                                                                                         
 154.  Error               connect ECONNREFUSED 127.0.0.1:8000                                           
                           at request                                                                    
                           inside "16 AI Service (FastAPI :8000) / Recommend - min > base -> 422"        
                                                                                                         
 155.  AssertionError      Status is one of [422]                                                        
                           expected undefined to be one of [ 422 ]                                       
                           at assertion:0 in test-script                                                 
                           inside "16 AI Service (FastAPI :8000) / Recommend - min > base -> 422"        
                                                                                                         
 156.  AssertionError      Response time < 3000ms                                                        
                           expected undefined to be a number or a date                                   
                           at assertion:1 in test-script                                                 
                           inside "16 AI Service (FastAPI :8000) / Recommend - min > base -> 422"        
                                                                                                         
 157.  Error               connect ECONNREFUSED 127.0.0.1:8000                                           
                           at request                                                                    
                           inside "16 AI Service (FastAPI :8000) / Recommend - departure_dow 9 -> 422"   
                                                                                                         
 158.  AssertionError      Status is one of [422]                                                        
                           expected undefined to be one of [ 422 ]                                       
                           at assertion:0 in test-script                                                 
                           inside "16 AI Service (FastAPI :8000) / Recommend - departure_dow 9 -> 422"   
                                                                                                         
 159.  AssertionError      Response time < 3000ms                                                        
                           expected undefined to be a number or a date                                   
                           at assertion:1 in test-script                                                 
                           inside "16 AI Service (FastAPI :8000) / Recommend - departure_dow 9 -> 422"   
                                                                                                         
 160.  Error               connect ECONNREFUSED 127.0.0.1:8000                                           
                           at request                                                                    
                           inside "16 AI Service (FastAPI :8000) / Recommend - extra field -> 422"       
                                                                                                         
 161.  AssertionError      Status is one of [422]                                                        
                           expected undefined to be one of [ 422 ]                                       
                           at assertion:0 in test-script                                                 
                           inside "16 AI Service (FastAPI :8000) / Recommend - extra field -> 422"       
                                                                                                         
 162.  AssertionError      Response time < 3000ms                                                        
                           expected undefined to be a number or a date                                   
                           at assertion:1 in test-script                                                 
                           inside "16 AI Service (FastAPI :8000) / Recommend - extra field -> 422"       
                                                                                                         
 163.  Error               connect ECONNREFUSED 127.0.0.1:8000                                           
                           at request                                                                    
                           inside "16 AI Service (FastAPI :8000) / Recommend - valid -> 200, fare within 
                           bounds"                                                                       
                                                                                                         
 164.  AssertionError      Status is one of [200]                                                        
                           expected undefined to be one of [ 200 ]                                       
                           at assertion:0 in test-script                                                 
                           inside "16 AI Service (FastAPI :8000) / Recommend - valid -> 200, fare within 
                           bounds"                                                                       
                                                                                                         
 165.  AssertionError      Response time < 3000ms                                                        
                           expected undefined to be a number or a date                                   
                           at assertion:1 in test-script                                                 
                           inside "16 AI Service (FastAPI :8000) / Recommend - valid -> 200, fare within 
                           bounds"                                                                       
                                                                                                         
 166.  AssertionError      fare between min and max                                                      
                           expected undefined to be a number or a date                                   
                           at assertion:3 in test-script                                                 
                           inside "16 AI Service (FastAPI :8000) / Recommend - valid -> 200, fare within 
                           bounds"                                                                       
                                                                                                         
 167.  Error               connect ECONNREFUSED 127.0.0.1:8000                                           
                           at request                                                                    
                           inside "16 AI Service (FastAPI :8000) / RAG chat - no secret -> 401"          
                                                                                                         
 168.  AssertionError      Status is one of [401]                                                        
                           expected undefined to be one of [ 401 ]                                       
                           at assertion:0 in test-script                                                 
                           inside "16 AI Service (FastAPI :8000) / RAG chat - no secret -> 401"          
                                                                                                         
 169.  AssertionError      Response time < 3000ms                                                        
                           expected undefined to be a number or a date                                   
                           at assertion:1 in test-script                                                 
                           inside "16 AI Service (FastAPI :8000) / RAG chat - no secret -> 401"          
                                                                                                         
 170.  Error               connect ECONNREFUSED 127.0.0.1:8000                                           
                           at request                                                                    
                           inside "16 AI Service (FastAPI :8000) / RAG chat - empty message -> 422"      
                                                                                                         
 171.  AssertionError      Status is one of [422]                                                        
                           expected undefined to be one of [ 422 ]                                       
                           at assertion:0 in test-script                                                 
                           inside "16 AI Service (FastAPI :8000) / RAG chat - empty message -> 422"      
                                                                                                         
 172.  AssertionError      Response time < 3000ms                                                        
                           expected undefined to be a number or a date                                   
                           at assertion:1 in test-script                                                 
                           inside "16 AI Service (FastAPI :8000) / RAG chat - empty message -> 422"      
                                                                                                         
 173.  Error               connect ECONNREFUSED 127.0.0.1:8000                                           
                           at request                                                                    
                           inside "16 AI Service (FastAPI :8000) / RAG chat - bad history role -> 422"   
                                                                                                         
 174.  AssertionError      Status is one of [422]                                                        
                           expected undefined to be one of [ 422 ]                                       
                           at assertion:0 in test-script                                                 
                           inside "16 AI Service (FastAPI :8000) / RAG chat - bad history role -> 422"   
                                                                                                         
 175.  AssertionError      Response time < 3000ms                                                        
                           expected undefined to be a number or a date                                   
                           at assertion:1 in test-script                                                 
                           inside "16 AI Service (FastAPI :8000) / RAG chat - bad history role -> 422"   
                                                                                                         
 176.  Error               connect ECONNREFUSED 127.0.0.1:8000                                           
                           at request                                                                    
                           inside "16 AI Service (FastAPI :8000) / RAG chat - valid -> 200"              
                                                                                                         
 177.  AssertionError      Status is one of [200, 503]                                                   
                           expected undefined to be one of [ 200, 503 ]                                  
                           at assertion:0 in test-script                                                 
                           inside "16 AI Service (FastAPI :8000) / RAG chat - valid -> 200"              
                                                                                                         
 178.  AssertionError      Response time < 3000ms                                                        
                           expected undefined to be a number or a date                                   
                           at assertion:1 in test-script                                                 
                           inside "16 AI Service (FastAPI :8000) / RAG chat - valid -> 200"              
                                                                                                         
 179.  Error               connect ECONNREFUSED 127.0.0.1:8000                                           
                           at request                                                                    
                           inside "16 AI Service (FastAPI :8000) / RAG intents - no secret -> 401"       
                                                                                                         
 180.  AssertionError      Status is one of [401]                                                        
                           expected undefined to be one of [ 401 ]                                       
                           at assertion:0 in test-script                                                 
                           inside "16 AI Service (FastAPI :8000) / RAG intents - no secret -> 401"       
                                                                                                         
 181.  AssertionError      Response time < 3000ms                                                        
                           expected undefined to be a number or a date                                   
                           at assertion:1 in test-script                                                 
                           inside "16 AI Service (FastAPI :8000) / RAG intents - no secret -> 401"       
                                                                                                         
 182.  Error               connect ECONNREFUSED 127.0.0.1:8000                                           
                           at request                                                                    
                           inside "16 AI Service (FastAPI :8000) / RAG intents - valid -> 200"           
                                                                                                         
 183.  AssertionError      Status is one of [200]                                                        
                           expected undefined to be one of [ 200 ]                                       
                           at assertion:0 in test-script                                                 
                           inside "16 AI Service (FastAPI :8000) / RAG intents - valid -> 200"           
                                                                                                         
 184.  AssertionError      Response time < 3000ms                                                        
                           expected undefined to be a number or a date                                   
                           at assertion:1 in test-script                                                 
                           inside "16 AI Service (FastAPI :8000) / RAG intents - valid -> 200"           
                                                                                                         
 185.  AssertionError      intents array                                                                 
                           expected undefined to be an array                                             
                           at assertion:3 in test-script                                                 
                           inside "16 AI Service (FastAPI :8000) / RAG intents - valid -> 200"           
                                                                                                         
 186.  Error               connect ECONNREFUSED 127.0.0.1:8000                                           
                           at request                                                                    
                           inside "16 AI Service (FastAPI :8000) / RAG reindex - no secret -> 401"       
                                                                                                         
 187.  AssertionError      Status is one of [401]                                                        
                           expected undefined to be one of [ 401 ]                                       
                           at assertion:0 in test-script                                                 
                           inside "16 AI Service (FastAPI :8000) / RAG reindex - no secret -> 401"       
                                                                                                         
 188.  AssertionError      Response time < 3000ms                                                        
                           expected undefined to be a number or a date                                   
                           at assertion:1 in test-script                                                 
                           inside "16 AI Service (FastAPI :8000) / RAG reindex - no secret -> 401"       
                                                                                                         
 189.  Error               connect ECONNREFUSED 127.0.0.1:8000                                           
                           at request                                                                    
                           inside "16 AI Service (FastAPI :8000) / RAG reindex - valid -> 200"           
                                                                                                         
 190.  AssertionError      Status is one of [200]                                                        
                           expected undefined to be one of [ 200 ]                                       
                           at assertion:0 in test-script                                                 
                           inside "16 AI Service (FastAPI :8000) / RAG reindex - valid -> 200"           
                                                                                                         
 191.  AssertionError      Response time < 3000ms                                                        
                           expected undefined to be a number or a date                                   
                           at assertion:1 in test-script                                                 
                           inside "16 AI Service (FastAPI :8000) / RAG reindex - valid -> 200"           
                                                                                                         
 192.  AssertionError      Status is one of [200]                                                        
                           expected 401 to be one of [ 200 ]                                             
                           at assertion:0 in test-script                                                 
                           inside "17 Logout (run last) / Logout -> 200"                                 
                                                                                                         
 193.  AssertionError      status = success                                                              
                           expected 'error' to deeply equal 'success'                                    
                           at assertion:3 in test-script                                                 
                           inside "17 Logout (run last) / Logout -> 200"                                 
Publishing run details to postman cloud is currently supported only for collections specified via postman collection id or collections belonging to git linked APIs
Refer: https://go.pstmn.io/postman-cli-faq
rehmanali@rehmanali:~/Downloads/Bus_Ticket_Reservation-main$ tests/postman/task5/run_task5.sh\
> ^C
rehmanali@rehmanali:~/Downloads/Bus_Ticket_Reservation-main$ tests/postman/task5/run_task5.sh
Admin email: zeyam0888@gmail.com\
Admin password: 
Running Task 5 collection against http://localhost:8080 ...
Running your collection...
Generating run output...
  ↳ /home/rehmanali/Downloads/Bus_Ticket_Reservation-main/tests/postman/task5/results/20261129_205835
postman

Task 5 - Bus Reservation API Testing

Root 1. POST Login (admin) - positive

  POST http://localhost:8080/api/user/login.php [400 Bad Request, 466 B, 27 ms]
  1. Status code is 200
  Pass  Response time < 2000ms
  Pass  Content-Type is JSON
  2. status field = success
  3. access_token is a JWT
  4. refresh_token returned
  5. expires_in = 900
  6. data.role = admin
  7. data.email matches login
  Pass  password hash not leaked

Root 2. POST Login wrong password - NEGATIVE

  POST http://localhost:8080/api/user/login.php [400 Bad Request, 466 B, 20 ms]
  8. Status code is 401
  Pass  Response time < 2000ms
  Pass  Content-Type is JSON
  Pass  status field = error
  Pass  message is present
  9. message = Invalid email or password.
  Pass  no access_token returned

Root 3. GET Admin dashboard without token - NEGATIVE

  GET http://localhost:8080/api/admin/dashboard.php [401 Unauthorized, 511 B, 5 ms]
  Pass  Status code is 401
  Pass  Response time < 2000ms
  Pass  Content-Type is JSON
  Pass  status field = error
  Pass  message is present
  Pass  message mentions authentication

Root 4. GET All buses - positive

  GET http://localhost:8080/api/buses/getBuses.php [200 OK, 470 B, 21 ms]
  Pass  Status code is 200
  Pass  Response time < 2000ms
  Pass  Content-Type is JSON
  Pass  status field = success
  Pass  data is an array
  Pass  total equals data length
  Pass  each bus has required fields

Root 5. POST Create bus - positive

  POST http://localhost:8080/api/buses/create_bus.php [401 Unauthorized, 500 B, 4 ms]
 10. Status code is 201
  Pass  Response time < 2000ms
  Pass  Content-Type is JSON
 11. status field = success
 12. message = Bus created successfully.
 13. bus_id is a positive number

Root 6. POST Create bus duplicate registration - NEGATIVE

  POST http://localhost:8080/api/buses/create_bus.php [401 Unauthorized, 500 B, 3 ms]
 14. Status code is 409
  Pass  Response time < 2000ms
  Pass  Content-Type is JSON
  Pass  status field = error
  Pass  message is present
 15. message mentions already exists

Root 7. POST Create bus missing fields - NEGATIVE

  POST http://localhost:8080/api/buses/create_bus.php [401 Unauthorized, 500 B, 4 ms]
 16. Status code is 400
  Pass  Response time < 2000ms
  Pass  Content-Type is JSON
  Pass  status field = error
  Pass  message is present
 17. message lists required fields

Root 8. PUT Update bus - positive

  PUT http://localhost:8080/api/buses/update_bus.php [401 Unauthorized, 500 B, 3 ms]
 18. Status code is 200
  Pass  Response time < 2000ms
  Pass  Content-Type is JSON
 19. status field = success
 20. message = Bus updated successfully.

Root 9. PUT Update bus without bus_id - NEGATIVE

  PUT http://localhost:8080/api/buses/update_bus.php [401 Unauthorized, 500 B, 4 ms]
 21. Status code is 400
  Pass  Response time < 2000ms
  Pass  Content-Type is JSON
  Pass  status field = error
  Pass  message is present
 22. message = bus_id is required.

Root 10. GET Verify bus was updated

  GET http://localhost:8080/api/buses/getBuses.php [200 OK, 470 B, 21 ms]
  Pass  Status code is 200
  Pass  Response time < 2000ms
  Pass  Content-Type is JSON
  Pass  status field = success
 23. updated bus exists
 24. bus_type = Business Class
 25. total_capacity = 45
 26. registration_number updated

Root 11. DELETE Bus without bus_id - NEGATIVE

  DELETE http://localhost:8080/api/buses/delete_bus.php [401 Unauthorized, 500 B, 2 ms]
 27. Status code is 400
  Pass  Response time < 2000ms
  Pass  Content-Type is JSON
  Pass  status field = error
  Pass  message is present
 28. message = bus_id is required.

Root 12. DELETE Bus - positive

  DELETE http://localhost:8080/api/buses/delete_bus.php [401 Unauthorized, 500 B, 3 ms]
 29. Status code is 200
  Pass  Response time < 2000ms
  Pass  Content-Type is JSON
 30. status field = success
 31. message confirms deletion

Root 13. GET Verify bus was deleted

  GET http://localhost:8080/api/buses/getBuses.php [200 OK, 470 B, 22 ms]
  Pass  Status code is 200
  Pass  Response time < 2000ms
  Pass  Content-Type is JSON
  Pass  status field = success
  Pass  deleted bus not in list

--------------------------------------------------------------------
|                         |           executed |            failed |
--------------------------+--------------------+--------------------
|              iterations |                  1 |                 0 |
--------------------------+--------------------+--------------------
|                requests |                 13 |                 0 |
--------------------------+--------------------+--------------------
|            test-scripts |                 13 |                 0 |
--------------------------+--------------------+--------------------
|      prerequest-scripts |                  0 |                 0 |
--------------------------+--------------------+--------------------
|              assertions |                 83 |                31 |
--------------------------------------------------------------------
| total run duration: 451 ms                                       |
--------------------------------------------------------------------
| total data received: 736 B (approx)                              |
--------------------------------------------------------------------
| average response time: 10 ms [min: 2 ms, max: 27 ms, s.d.: 9 ms] |
--------------------------------------------------------------------

   #  failure         detail                                                                                            
                                                                                                                        
 01.  AssertionError  Status code is 200                                                                                
                      expected response to have status code 200 but got 400                                             
                      at assertion:0 in test-script                                                                     
                      inside "1. POST Login (admin) - positive"                                                         
                                                                                                                        
 02.  AssertionError  status field = success                                                                            
                      expected 'error' to deeply equal 'success'                                                        
                      at assertion:3 in test-script                                                                     
                      inside "1. POST Login (admin) - positive"                                                         
                                                                                                                        
 03.  TypeError       access_token is a JWT                                                                             
                      Cannot read properties of undefined (reading 'split')                                             
                      at assertion:4 in test-script                                                                     
                      inside "1. POST Login (admin) - positive"                                                         
                                                                                                                        
 04.  AssertionError  refresh_token returned                                                                            
                      expected undefined to be a string                                                                 
                      at assertion:5 in test-script                                                                     
                      inside "1. POST Login (admin) - positive"                                                         
                                                                                                                        
 05.  AssertionError  expires_in = 900                                                                                  
                      expected undefined to deeply equal 900                                                            
                      at assertion:6 in test-script                                                                     
                      inside "1. POST Login (admin) - positive"                                                         
                                                                                                                        
 06.  TypeError       data.role = admin                                                                                 
                      Cannot read properties of undefined (reading 'role')                                              
                      at assertion:7 in test-script                                                                     
                      inside "1. POST Login (admin) - positive"                                                         
                                                                                                                        
 07.  TypeError       data.email matches login                                                                          
                      Cannot read properties of undefined (reading 'email')                                             
                      at assertion:8 in test-script                                                                     
                      inside "1. POST Login (admin) - positive"                                                         
                                                                                                                        
 08.  AssertionError  Status code is 401                                                                                
                      expected response to have status code 401 but got 400                                             
                      at assertion:0 in test-script                                                                     
                      inside "2. POST Login wrong password - NEGATIVE"                                                  
                                                                                                                        
 09.  AssertionError  message = Invalid email or password.                                                              
                      expected 'Email and password are required.' to deeply equal 'Invalid email or password.'          
                      at assertion:5 in test-script                                                                     
                      inside "2. POST Login wrong password - NEGATIVE"                                                  
                                                                                                                        
 10.  AssertionError  Status code is 201                                                                                
                      expected response to have status code 201 but got 401                                             
                      at assertion:0 in test-script                                                                     
                      inside "5. POST Create bus - positive"                                                            
                                                                                                                        
 11.  AssertionError  status field = success                                                                            
                      expected 'error' to deeply equal 'success'                                                        
                      at assertion:3 in test-script                                                                     
                      inside "5. POST Create bus - positive"                                                            
                                                                                                                        
 12.  AssertionError  message = Bus created successfully.                                                               
                      expected 'Access denied. Invalid token.' to deeply equal 'Bus created successfully.'              
                      at assertion:4 in test-script                                                                     
                      inside "5. POST Create bus - positive"                                                            
                                                                                                                        
 13.  AssertionError  bus_id is a positive number                                                                       
                      expected NaN to be above +0                                                                       
                      at assertion:5 in test-script                                                                     
                      inside "5. POST Create bus - positive"                                                            
                                                                                                                        
 14.  AssertionError  Status code is 409                                                                                
                      expected response to have status code 409 but got 401                                             
                      at assertion:0 in test-script                                                                     
                      inside "6. POST Create bus duplicate registration - NEGATIVE"                                     
                                                                                                                        
 15.  AssertionError  message mentions already exists                                                                   
                      expected 'Access denied. Invalid token.' to include 'already exists'                              
                      at assertion:5 in test-script                                                                     
                      inside "6. POST Create bus duplicate registration - NEGATIVE"                                     
                                                                                                                        
 16.  AssertionError  Status code is 400                                                                                
                      expected response to have status code 400 but got 401                                             
                      at assertion:0 in test-script                                                                     
                      inside "7. POST Create bus missing fields - NEGATIVE"                                             
                                                                                                                        
 17.  AssertionError  message lists required fields                                                                     
                      expected 'Access denied. Invalid token.' to deeply equal 'bus_type, registration_number, and to…' 
                      at assertion:5 in test-script                                                                     
                      inside "7. POST Create bus missing fields - NEGATIVE"                                             
                                                                                                                        
 18.  AssertionError  Status code is 200                                                                                
                      expected response to have status code 200 but got 401                                             
                      at assertion:0 in test-script                                                                     
                      inside "8. PUT Update bus - positive"                                                             
                                                                                                                        
 19.  AssertionError  status field = success                                                                            
                      expected 'error' to deeply equal 'success'                                                        
                      at assertion:3 in test-script                                                                     
                      inside "8. PUT Update bus - positive"                                                             
                                                                                                                        
 20.  AssertionError  message = Bus updated successfully.                                                               
                      expected 'Access denied. Invalid token.' to deeply equal 'Bus updated successfully.'              
                      at assertion:4 in test-script                                                                     
                      inside "8. PUT Update bus - positive"                                                             
                                                                                                                        
 21.  AssertionError  Status code is 400                                                                                
                      expected response to have status code 400 but got 401                                             
                      at assertion:0 in test-script                                                                     
                      inside "9. PUT Update bus without bus_id - NEGATIVE"                                              
                                                                                                                        
 22.  AssertionError  message = bus_id is required.                                                                     
                      expected 'Access denied. Invalid token.' to deeply equal 'bus_id is required.'                    
                      at assertion:5 in test-script                                                                     
                      inside "9. PUT Update bus without bus_id - NEGATIVE"                                              
                                                                                                                        
 23.  AssertionError  updated bus exists                                                                                
                      expected undefined to be an object                                                                
                      at assertion:4 in test-script                                                                     
                      inside "10. GET Verify bus was updated"                                                           
                                                                                                                        
 24.  TypeError       bus_type = Business Class                                                                         
                      Cannot read properties of undefined (reading 'bus_type')                                          
                      at assertion:5 in test-script                                                                     
                      inside "10. GET Verify bus was updated"                                                           
                                                                                                                        
 25.  TypeError       total_capacity = 45                                                                               
                      Cannot read properties of undefined (reading 'total_capacity')                                    
                      at assertion:6 in test-script                                                                     
                      inside "10. GET Verify bus was updated"                                                           
                                                                                                                        
 26.  TypeError       registration_number updated                                                                       
                      Cannot read properties of undefined (reading 'registration_number')                               
                      at assertion:7 in test-script                                                                     
                      inside "10. GET Verify bus was updated"                                                           
                                                                                                                        
 27.  AssertionError  Status code is 400                                                                                
                      expected response to have status code 400 but got 401                                             
                      at assertion:0 in test-script                                                                     
                      inside "11. DELETE Bus without bus_id - NEGATIVE"                                                 
                                                                                                                        
 28.  AssertionError  message = bus_id is required.                                                                     
                      expected 'Access denied. Invalid token.' to deeply equal 'bus_id is required.'                    
                      at assertion:5 in test-script                                                                     
                      inside "11. DELETE Bus without bus_id - NEGATIVE"                                                 
                                                                                                                        
 29.  AssertionError  Status code is 200                                                                                
                      expected response to have status code 200 but got 401                                             
                      at assertion:0 in test-script                                                                     
                      inside "12. DELETE Bus - positive"                                                                
                                                                                                                        
 30.  AssertionError  status field = success                                                                            
                      expected 'error' to deeply equal 'success'                                                        
                      at assertion:3 in test-script                                                                     
                      inside "12. DELETE Bus - positive"                                                                
                                                                                                                        
 31.  AssertionError  message confirms deletion                                                                         
                      expected 'Access denied. Invalid token.' to include 'deleted successfully'                        
                      at assertion:4 in test-script                                                                     
                      inside "12. DELETE Bus - positive"                                                                
Publishing run details to postman cloud is currently supported only for collections specified via postman collection id or collections belonging to git linked APIs
Refer: https://go.pstmn.io/postman-cli-faq

✓ Output generated
  Folder: /home/rehmanali/Downloads/Bus_Ticket_Reservation-main/tests/postman/task5/results/20261129_205835
    ↳ task-5-bus-reservation-api-testing-2026-11-29-20-59-48.collection-run-summary.yaml
    ↳ task-5-bus-reservation-api-testing-2026-11-29-20-59-48.collection-run-executions.yaml

Results saved in: /home/rehmanali/Downloads/Bus_Ticket_Reservation-main/tests/postman/task5/results/20261129_205835
  - run_output.txt            (full console results, use for report/screenshot)
  - *.collection-run-*.yaml   (Postman run summary + executions)
  - Task5_BusReservation.postman_collection.json (exported collection)
SOME TESTS FAILED (exit code 1)
rehmanali@rehmanali:~/Downloads/Bus_Ticket_Reservation-main$ 