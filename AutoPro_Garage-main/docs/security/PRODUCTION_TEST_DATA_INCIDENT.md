# Production Test-Data Incident — Read-Only Inventory

**Date:** 2026-11-29
**Mode:** SELECT-only inspection with `SET SESSION TRANSACTION READ ONLY`. **No INSERT/UPDATE/DELETE was executed. No cleanup was performed.**
**Database identity:** **REDACTED** per instruction. Referred to as **DB-A** — the database selected by `app/config/local.php` on this workstation. It is a **local MAMP database**, not the staging or production server. Host, port, username, password, and database name are deliberately not repeated here.

---

## 1. Method

1. Read `app/config/local.php` without printing credentials (host/port/name used only to open a connection).
2. Opened PDO with `SET SESSION TRANSACTION READ ONLY`.
3. Searched the reported markers:
   - `Routine oil service and safety brake inspection`
   - `New vehicle first checkup`
   - `BK-####-NEW` (pattern) — note: this marker lives in `vehicles.plate_number`, not appointments
   - `TEST-CUST-1`
4. Followed relationships: customer → vehicles → appointments → job cards → invoices → payments.
5. Inspected `audit_logs` only for the specific affected record IDs (no bulk dump).
6. Compared creation timestamps against the known test-run window (2026-11-29 10:53).
7. Checked derived side effects in `sms_logs` (by `related_entity_type`/`related_entity_id`) and `notifications` (by creation window) — no message content or phone numbers reproduced.

---

## 2. Confirmed findings (high confidence)

### 2.1 Records created by the booking test suite

| Table | PK | Key fields | Created | Assessment |
|---|---|---|---|---|
| `appointments` | **17** | `APT-2026-00017`, customer 8, vehicle 8, service NULL, 2026-12-02 14:00, status `scheduled`, description = marker 1 | 2026-11-29 **10:53:36** | **CONFIRMED test-generated** |
| `appointments` | **18** | `APT-2026-00018`, customer 8, vehicle 18, service NULL, 2026-12-02 14:00, status `scheduled`, description = marker 2 | 2026-11-29 **10:53:37** | **CONFIRMED test-generated** |
| `vehicles` | **18** | customer 8, plate `BK-7148-NEW` (pattern marker), Subaru Outback 2023, mileage 0 | 2026-11-29 **10:53:37** | **CONFIRMED test-generated** |
| `audit_logs` | **384** | `appointment_created`, module `appointments`, record 17, result `success` (no actor/IP reproduced) | 2026-11-29 **10:53:36** | **CONFIRMED side effect** |
| `audit_logs` | **385** | `appointment_created`, module `appointments`, record 18, result `success` | 2026-11-29 **10:53:37** | **CONFIRMED side effect** |

Evidence quality:
- Both description strings are **exact literals** in [customer_booking_suite.php:95](file:///C:/MAMP/htdocs/ALPHA-GARAGE/AutoPro_Garage-main/tests/customer_booking_suite.php#L95) and [:130](file:///C:/MAMP/htdocs/ALPHA-GARAGE/AutoPro_Garage-main/tests/customer_booking_suite.php#L130).
- `BK-7148-NEW` matches the runtime literal `'BK-' . rand(1000, 9999) . '-NEW'` at [customer_booking_suite.php:117](file:///C:/MAMP/htdocs/ALPHA-GARAGE/AutoPro_Garage-main/tests/customer_booking_suite.php#L117).
- The two rows were created **1 second apart**, with `created_by = 7` (a **customer** role user — the seeded test identity), which no staff workflow produces.
- `audit_logs` rows were written by `AppointmentService`; the vehicle row produced **no** audit entry because the suite inserts it with raw SQL — exactly matching the suite's code.

### 2.1b Derived notification / SMS rows (same window)

`AppointmentService` also inserted SMS-log and notification records for the two test bookings. Neither is covered by the audit chain, so they were not visible in the first pass.

| Table | IDs | Linkage | Contents (non-sensitive summary) |
|---|---|---|---|
| `sms_logs` | **195, 196** | `appointments` #17 | `booking_received` (customer) + `booking_received_staff` (receptionist), status `sent` |
| `sms_logs` | **197, 198** | `appointments` #18 | Same pair |
| `notifications` | **132, 133** | `link = appointments/` | Role `receptionist`, unread, created 10:53:37 |

All six rows were created 2026-11-29 **10:53:37**. Recipient phone numbers are deliberately not reproduced. Whether the SMS gateway actually delivered anything externally is **UNVERIFIED** (see §8).

### 2.2 The `TEST-CUST-1` marker was **not** written

`TEST-CUST-1` is only inserted if the test customer has **no active vehicle** — [customer_booking_suite.php:82-89](file:///C:/MAMP/htdocs/ALPHA-GARAGE/AutoPro_Garage-main/tests/customer_booking_suite.php#L82). The account already owned vehicle 8 (`ALICE-01`), so the branch was skipped. A full-column search of `customers` (name/phone/email/address) found **no** match. **Confirmed absent** — not a data-hiding concern.

### 2.3 Pre-existing seeded test identity (not created by the incident run)

| Table | PK | Field values (non-secret) | Created | Assessment |
|---|---|---|---|---|
| `users` | **7** | role `customer`, active | 2026-11-24 21:11 (seed) | Seeded test account |
| `customers` | **8** | name `Alice Customer`, email `alice@customer.example`, phone `+251911112233`, `user_id=7`, `created_by=7` | 2026-11-24 21:11:17 | Seeded test identity |
| `vehicles` | **8** | `ALICE-01`, Audi A6 2023, mileage 0 | 2026-11-24 21:11:17 | Seeded test vehicle |

**Root cause of the seed (confirmed by code):** [bin/seed_test_customer.php:63-64](file:///C:/MAMP/htdocs/ALPHA-GARAGE/AutoPro_Garage-main/bin/seed_test_customer.php#L63) calls `seedInDb('garage_management_system')` and then the test DB — i.e. it **intentionally writes to the production-config database** and resets the seeded account's password on every run ([line 44](file:///C:/MAMP/htdocs/ALPHA-GARAGE/AutoPro_Garage-main/bin/seed_test_customer.php#L44)). This is not part of the 2026-11-29 incident, but it is the reason the incident rows attached to a **real active login** in DB-A.

### 2.4 Separate pre-existing test artifact (likely unrelated)

| Table | Field | Created | Assessment |
|---|---|---|---|
| `job_cards` | `JOB-TEST-fd1012`, customer 8 | 2026-11-25 09:24:20 | **PRE-EXISTING test artifact (medium-high).** Name marker, customer 8, one day before the incident. **Not created by this run.** Establish ownership before any cleanup. |

---

## 3. Integrity checks on pre-existing data

| Check | Result |
|---|---|
| Customer 8 `updated_at` | `2026-11-24 21:11:17` = `registered_at` → **not modified** by the run |
| Vehicle 8 `updated_at` | `2026-11-24 21:11:17` = `created_at` → **not modified** |
| Vehicle 8 linkage | Appointment 17 references the **pre-existing** vehicle 8; the suite did not mutate it |
| Invoices / payments for the test data | **0** invoices, **0** job cards, **0** payments reference vehicle 18 |
| Login attempts on 2026-11-29 | **0 rows** — the suite's HTTP section never authenticated (it aborted before/at login) |
| Audit activity on 2026-11-29 | **Only** the two `appointment_created` rows (384, 385); no role-scope or IDOR denials |
| Tables modified | `appointments` (+2), `vehicles` (+1), `audit_logs` (+2), `sms_logs` (+4), `notifications` (+2). Nothing else detected. |
| Side effect | `AUTO_INCREMENT` advanced: `appointments` → 19, `vehicles` → 19 (normal, irreversible, harmless) |

`appointments` currently contains IDs **15, 17, 18** — **ID 16 is absent**. Whether it was previously deleted by an earlier test or manual action is **unverified**; record it as an inference, not a fact.

---

## 4. Confidence statement

| Item | Confidence | Basis |
|---|---|---|
| Appointments 17/18 and vehicle 18 are test-generated | **Very high (confirmed)** | Literal marker match, 1-second window, customer-role `created_by`, audit pairing |
| Audit rows 384/385 belong to the above | **Very high** | Same second, same record IDs, same module |
| SMS logs 195–198 and notifications 132–133 belong to the above | **Very high** | FK-style `related_entity_id` 17/18 and identical second; booking event types |
| Customer 8 / user 7 / vehicle 8 are a seeded test identity | **High** | Seed script writes them explicitly; example-domain email; deterministic values |
| `JOB-TEST-fd1012` is also test data | **Medium-high** | Marker name + customer 8; created earlier; exact origin unverified |
| "No other tables affected" | **High** | Targeted relationship checks; not a byte-for-byte historical diff |
| Appointment 16 was deleted | **Low / inferred** | ID gap only |

---

## 5. Root cause chain

1. `tests/customer_booking_suite.php` has **no database guard**; it loads `app/bootstrap.php` — [line 8](file:///C:/MAMP/htdocs/ALPHA-GARAGE/AutoPro_Garage-main/tests/customer_booking_suite.php#L8).
2. With no `GMS_DB_NAME` in the environment, `app/config/database.php` falls back to `app/config/local.php` — [database.php:12-28](file:///C:/MAMP/htdocs/ALPHA-GARAGE/AutoPro_Garage-main/app/config/database.php#L12).
3. Section 3 of the suite calls `AppointmentService::create()` and raw `INSERT INTO vehicles` — it writes to whatever DB step 2 selected.
4. The seeded test customer made the run look "valid" (an existing customer + vehicle), so the suite proceeded.
5. `bin/seed_test_customer.php` had earlier placed that test identity into DB-A.

---

## 6. Cleanup plan — PREPARED, **NOT EXECUTED**

> Requires explicit written approval. Do **not** run until approved.

### 6.1 Preconditions
1. Full logical backup of DB-A (schema + data) and verify restore capability.
2. Confirm no staff has converted appointments 17/18 to job cards or attached invoices since 2026-11-29 10:53.
3. Confirm customer 8 / user 7 / job card `JOB-TEST-fd1012` disposition with the owner (delete vs disable).
4. Perform in a maintenance window with no active sessions on those records.

### 6.2 FK constraints that shape the plan

- `appointments.vehicle_id → vehicles.id` **RESTRICT**
- `appointments.customer_id → customers.id` **RESTRICT**
- `vehicles.customer_id → customers.id` **RESTRICT**
- `job_cards.customer_id → customers.id` **RESTRICT** (blocks deleting customer 8 while `JOB-TEST-fd1012` exists)
- `customers.user_id/created_by → users.id` **SET NULL**
- `audit_logs` is append-only via triggers — **do not delete audit rows**

### 6.3 Recommended minimal cleanup (least destructive)

In one transaction, in this order:

1. Delete derived rows: `sms_logs` 195–198 and `notifications` 132–133 (no FK to appointments, but delete first so nothing references the test bookings).
2. Delete `appointments` 17 and 18 (only if still `scheduled`, still owned by customer 8).
3. Delete `vehicles` 18 (only if no appointment/job card/invoice references remain).
4. **Disable** user 7 (`is_active = 0`) and rotate/remove its password rather than deleting — avoids FK side effects and closes the known-default-password exposure.
5. Keep customer 8 and vehicle 8 for now (they are referenced by `JOB-TEST-fd1012`); schedule their removal together with the job card in a separate approved step.
6. Record a **new** audit entry describing the corrective action through the application (`AuditLogger`), preserving the hash chain. Never delete or rewrite 384/385.
7. Verify: counts return to the pre-run state — `appointments` 3 → 1 (ID 15 remains), `vehicles` 3 → 2 (IDs 8 and 16 remain), no orphans, audit chain verifies; no SMS/notification rows remain for 17/18.

### 6.4 Optional full de-seed (only with separate approval)

Remove `JOB-TEST-fd1012` (and its child rows) → appointments 17/18 → vehicle 18 → customer 8 → vehicle 8 → user 7. Higher blast radius; requires confirmed absence of real business use.

### 6.5 Rollback

Restore the verified backup, or re-insert the exact captured rows (all captured in §2). Audit rows are never rolled back — they are append-only evidence.

---

## 7. Risk if left as-is

| Risk | Severity |
|---|---|
| Active seeded customer login in DB-A with a hard-coded default password (in a tracked script) | **HIGH** |
| Two fake appointments visible on the workshop board / convertible to job cards | MEDIUM |
| Receptionist notification queue and SMS log show fictional bookings as real activity | MEDIUM |
| Test vehicle appears in customer-visible lists | LOW–MEDIUM |
| Audit chain shows test-origin events as if legitimate | LOW (but must be documented) |

No records have been deleted or updated. Cleanup awaits approval.

---

## 8. UNVERIFIED items

| ID | Item | Why unverified |
|---|---|---|
| **UV-I1** | Why appointment ID 16 is missing | ID gap only; no deletion audit row is available |
| **UV-I2** | Ownership and purpose of `JOB-TEST-fd1012` | Marker name and customer link suggest test data; creator/purpose not recorded |
| **UV-I3** | Whether customer 16 / vehicle 16 / appointment 15 are real or test-created | Outside the reported markers; not investigated further |
| **UV-I4** | Whether the SMS gateway externally delivered the four messages logged as `sent` for appointments 17/18 | The log row exists, but gateway delivery cannot be confirmed from the database; outbound side effects were not tested |