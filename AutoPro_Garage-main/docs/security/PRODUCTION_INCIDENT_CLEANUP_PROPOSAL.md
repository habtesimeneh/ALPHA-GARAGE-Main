# Production Incident Cleanup Proposal — Approval Required

**Date:** 2026-11-29
**Status:** PROPOSAL ONLY — **NO CLEANUP EXECUTED**
**Preservation mandate:** audit logs **384** and **385** must be preserved; no incident record may be deleted or modified without explicit approval. User **7** must not be disabled. No production SQL or migration was run for this proposal.

The source inventory is `docs/security/PRODUCTION_TEST_DATA_INCIDENT.md`. This document restates the exact records and proposes a least-destructive cleanup for review. It does not authorize the operator to execute it.

---

## 1. Confirmed incident records

| Table | PK | Linkage / non-secret identity | Created | Proposed disposition |
|---|---|---|---|---|
| `appointments` | 17 | `APT-2026-00017`, customer 8, vehicle 8, scheduled 2026-12-02 14:00, marker description 1 | 2026-11-29 10:53:36 | Candidate deletion after revalidation |
| `appointments` | 18 | `APT-2026-00018`, customer 8, vehicle 18, scheduled 2026-12-02 14:00, marker description 2 | 2026-11-29 10:53:37 | Candidate deletion after revalidation |
| `vehicles` | 18 | customer 8, `BK-7148-NEW`, Subaru Outback 2023, mileage 0 | 2026-11-29 10:53:37 | Candidate deletion after child-reference check |
| `audit_logs` | 384 | `appointment_created`, module `appointments`, record 17, result `success` | 2026-11-29 10:53:36 | **PRESERVE — never delete/modify** |
| `audit_logs` | 385 | `appointment_created`, module `appointments`, record 18, result `success` | 2026-11-29 10:53:37 | **PRESERVE — never delete/modify** |
| `sms_logs` | 195, 196 | related to appointment 17 (`booking_received` customer/staff), status `sent` | 2026-11-29 10:53:37 | Candidate deletion after approval |
| `sms_logs` | 197, 198 | related to appointment 18 (same events), status `sent` | 2026-11-29 10:53:37 | Candidate deletion after approval |
| `notifications` | 132, 133 | receptionist role alerts, link `appointments/`, unread | 2026-11-29 10:53:37 | Candidate deletion after approval |

Recipient phone numbers and message bodies are deliberately not reproduced.

## 2. Seeded identity — outside minimal cleanup

| Table | PK | Identity | Created | Disposition |
|---|---|---|---|---|
| `users` | 7 | customer role, active, seeded test identity | 2026-11-24 21:11 | **Do not disable or modify**; owner decision required |
| `customers` | 8 | `Alice Customer`, `user_id=7`, `created_by=7` | 2026-11-24 21:11:17 | Keep for minimal proposal; referenced by earlier artifacts |
| `vehicles` | 8 | `ALICE-01`, Audi A6 2023, customer 8 | 2026-11-24 21:11:17 | Keep for minimal proposal; appointment 17 references it |
| `job_cards` | marker `JOB-TEST-fd1012` | customer 8; exact PK not established in the read-only report | 2026-11-25 09:24:20 | Ownership/origin unverified; exclude from minimal cleanup |

The earlier run confirmed customer 8, vehicle 8 and their `updated_at` values were not modified by the 2026-11-29 booking run. It also confirmed no invoices, job cards or payments referenced vehicle 18.

## 3. Foreign keys and constraints that shape cleanup

- `appointments.vehicle_id → vehicles.id`: **RESTRICT**
- `appointments.customer_id → customers.id`: **RESTRICT**
- `vehicles.customer_id → customers.id`: **RESTRICT**
- `job_cards.customer_id → customers.id`: **RESTRICT** (blocks deleting customer 8 while `JOB-TEST-fd1012` exists)
- `customers.user_id` / `created_by → users.id`: **SET NULL**
- `audit_logs`: append-only triggers; direct UPDATE/DELETE are blocked, and the hash chain must remain intact. Rows 384/385 are evidence and remain in place.
- `sms_logs` and `notifications`: no enforcing FK to appointments in the reported schema; relationship is by `related_entity_type`/`related_entity_id` and time/link fields, so they must be deleted before the parent appointment if cleanup is approved.

## 4. Preconditions — all must be true before any write

1. Written approval from the system owner explicitly identifying the rows in §1 and stating that audit rows 384/385 are preserved.
2. Verified full logical backup of the configuration-target database, plus a successful restore rehearsal.
3. Re-read the target rows immediately before execution and confirm exact PKs, timestamps and relationships have not changed.
4. Confirm appointments 17/18 are still `scheduled`, still customer 8, and have no converted job cards, invoices, payments, or new dependent rows.
5. Confirm vehicle 18 has no remaining appointment/job-card/invoice references after the appointment step.
6. Confirm no staff has begun legitimate work on these bookings since 2026-11-29 10:53.
7. Maintenance window, application write pause, transaction owner and rollback owner named.
8. Audit-chain verification recorded before the change.
9. External SMS delivery status for 195–198 is either confirmed or explicitly accepted as unknown. Database deletion does not prove an SMS was not delivered externally.

## 5. Recommended minimal cleanup (Option A)

**Only after all preconditions and explicit written approval:**

1. Begin one transaction and lock/revalidate the target rows.
2. Delete `sms_logs` PKs 195, 196, 197, 198 only where the exact incident linkage still matches.
3. Delete `notifications` PKs 132, 133 only where the exact incident linkage still matches.
4. Delete `appointments` PKs 17 and 18 only where they are still the scheduled incident rows.
5. Delete `vehicles` PK 18 only if every dependent check returns zero.
6. Commit.
7. Append a new corrective audit entry through the application (`AuditLogger`) describing the approved cleanup, actor, time and reason. Do not edit rows 384/385 and do not insert a replacement for them.
8. Verify:
   - no orphaned child rows remain;
   - appointment 15 and pre-existing vehicle 8/16 state is unchanged;
   - `audit_logs` count and hash chain remain valid;
   - user 7/customer 8/vehicle 8 are unchanged;
   - no other appointment/vehicle/audit/SMS/notification row changed.
9. Record counts before/after without printing personal data.

**Auto-increment note:** the original incident advanced `appointments.AUTO_INCREMENT` to 19 and `vehicles.AUTO_INCREMENT` to 19. Deleting rows does not rewind these counters; this is expected and harmless.

## 6. Optional full de-seed (Option B) — separate approval required

This is higher risk and is **not recommended as part of the minimal incident cleanup**:

1. Establish ownership and exact PK/dependencies for `JOB-TEST-fd1012` and all of its child rows.
2. Establish ownership of customer 8, vehicle 8, user 7 and any other records tied to them.
3. Decide whether user 7 should be deleted or disabled; the current instruction explicitly prohibits disabling it, so no such action may be taken without a new explicit instruction.
4. Obtain separate written approval naming every additional PK and dependency.
5. Prepare a separate transaction/rollback plan and execute only after that approval.

Do not infer that rows are disposable from names or labels alone.

## 7. Rollback

- Preferred: restore the verified backup in the maintenance window and re-run the incident audit.
- Alternative: restore the exact captured incident rows in reverse dependency order, preserving original PKs/timestamps. Audit rows 384/385 must not be restored by DELETE/rewrite; if they were inadvertently touched, stop and treat it as a new integrity incident.
- Record the rollback decision and actor in the change log.

## 8. Risk if left unchanged

| Risk | Severity |
|---|---|
| Fake scheduled appointments may be converted to job cards or appear on workshop boards | MEDIUM–HIGH |
| Receptionist notification queue and SMS logs present fictional bookings as real activity | MEDIUM |
| Test vehicle appears in customer-visible lists | LOW–MEDIUM |
| Seeded customer identity remains active and reachable | HIGH until owner disposition/rotation is verified |
| Audit rows 384/385 remain as accurate evidence and are not a reason to delete them | LOW — preserve |

## 9. Approval record

- System owner: ____________________
- Approved option (A/B/reject): ____________________
- Approved PKs: ____________________
- Backup/restore evidence: ____________________
- Maintenance window: ____________________
- Date/time: ____________________
- Signature/change ticket: ____________________

Until this section is completed by the owner, the status remains **NO CLEANUP AUTHORIZED / NO CLEANUP EXECUTED**.