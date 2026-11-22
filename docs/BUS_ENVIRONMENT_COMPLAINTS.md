# Bus Environment Complaints

The existing authenticated support chat now supports a stateful bus-environment complaint flow. A complaint draft is stored per authenticated user in `complaint_drafts`; the assistant collects missing description, date, and route information and presents a summary before submission. A user can cancel at any point.

## Backend ownership

- `config/complaints.php` performs deterministic extraction, category/severity rules, booking matching, draft transitions, and transactional submission.
- The authenticated JWT user is the only source of identity. Booking matching is restricted by `booking.user_id`.
- A complaint is never reported as submitted until the database transaction creates the complaint, details, verification log, activity log, and unique admin notification.
- Verification is independent from complaint status: `VERIFIED`, `PARTIALLY_VERIFIED`, `UNVERIFIED`, and `MISMATCH`.
- Critical safety terms create an `ESCALATED` complaint with urgent admin priority and immediate safety guidance.

## Database rollout

Apply [`migrations/003_bus_complaints.sql`](../migrations/003_bus_complaints.sql) after the existing schema/migrations. Fresh installations also include the complaint tables in [`database/schema.sql`](../database/schema.sql).

The migration creates draft, complaint, structured-details, protected attachment metadata, verification-history, activity-history, and deduplicated admin-notification tables. Optional JPG, PNG, and PDF uploads are accepted through the authenticated attachment endpoint and stored outside the web root.

## APIs

- `POST /api/support/chat.php` — existing chat endpoint, now routes active complaint conversations through the server-side complaint workflow.
- `GET /api/admin/complaints.php` — admin-only list, KPI counts, filters, search, and pagination.
- `GET /api/admin/complaint_detail.php?id=<id>` — admin-only complaint, journey, verification, attachment metadata, and activity history.
- `PUT /api/admin/update_complaint.php` — admin-only audited status, priority, assignment, and resolution update.
- `POST /api/support/complaint_attachment.php` — authenticated owner-only upload for a submitted complaint (`multipart/form-data`, max 10 MB).

The dashboard tab is **Bus Environment Complaints**. Evidence is optional and there is intentionally no public file-serving endpoint; administrators receive metadata until a protected download mechanism is added.
