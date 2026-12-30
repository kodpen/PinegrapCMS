---
name: privacy-request-by-api
description: Plan (owner 2026-12-30, poll 13513): a connected system opens a personal data erasure request over the API and a person decides it in the Privacy centre; the route's rules, steps PRA1-PRA2
---

## What did the owner decide?
- Owner (2026-12-30, poll 13513): "Bu sürüme girsin". A connected system may open a request to erase a person's data over the API; a person still decides it in the Privacy centre. Before the cut (`workflow/decisions-made-product-481.md`).

## What does the route do? (Architect, 2026-12-30)
- `POST /privacy/requests` in `includes/api/resources/privacy.php`, one row in `api_schema()`, `'dry_run' => true`.
- Body: `email` (required, `workflow/decisions-made-product-143.md`), `name`, `message`, `received_on` (Y-m-d, never in the future), `kind` (optional; `erasure` is the only value taken, another answers 422 on `kind`).
- One road: `pg_privacy_request_from_input()` and `pg_privacy_request_add()` with source `api`, as eBay's notice does (`pg_ebay_record_deletion()`); no second insert or set of limits. `created_by` 0; the audit line names the application already (`pg_audit_actor()`).
- The row is `open` at once, its 30 days from `received_on` or now, `verified_at` 0: Send refuses until staff ticks "I checked who asks", as today.
- One bell line `privacy_request` for managers and up, worded for an application's request.
- While an erasure request for the same address is open, whatever its source, the call writes and rings nothing and answers 200 with that request; a new one answers 201. The answer is the list's `PrivacyRequest`: no message, no answer.
- The route never erases, answers, refuses, ticks the check, mails the person or makes a proof link.
- No table, column, setting or migration step: `privacy_requests.source` is VARCHAR(16).

## Who may call it? (Architect, 2026-12-30)
- A new scope `privacy:write`, the write of the Privacy group in `api_scope_groups()`; ceiling roles 0-2 beside `privacy:read` in `api_owner_scopes()`; off in the five OAuth presets; not in `api_plugin_writes()`, so no assistant's or plugin's key holds it unless an administrator adds it in Application Access.
- The permission screen's line no longer says "read only". The MCP tool comes by the route rule; its text says it opens a request and erases nothing.

## How does the panel show it?
- `pg_privacy_request_labels()`: source `api` reads "Application".
- `pg_privacy_request_source_text()`: "Proof of the address" reads "Sent by an application, not proven"; the hint under Answer's step 1 reads "An application sent this request. Nobody here checked who asks: check before you answer." Its last branch ("Proven by its link") never words an `api` row.
- The bell: "An application sent an erasure request", pointing to the Privacy centre's Data requests.
- Turkish with `php tools/tr_add.php`; the de, es and fr packs in the same PR.

## What are the steps?
- PRA1 (M) `free` after #23743: all of the above in one PR, with the tests and the run below.
- PRA2 (S) after PRA1, by the architect: close-out; this file is deleted.

## What does PRA1 prove?
- Tests, red first: the row written (source, status, dates, `verified_at` 0); a second call for an open request; another kind; no address; a future day; a role-3 owner's key answers 403; the assistant and plugin lists lack the scope; a rehearsal writes nothing; no mail leaves; the words of an `api` row.
- Sandbox: one call with a made-up person, the drawer opened, "Screen check" filled.
- The customer delete's description names this route as the road for an erasure request.
- Memory: `api/api-privacy-routes.md`, `core/privacy-requests.md`; the architect's line of 2026-11-21 in `core/privacy-centre-decisions.md` corrected.
- PR body: `[NEW] Added opening a personal data erasure request over the API; a person decides it in the Privacy centre.`

## What is left out?
- Not in the owner's yes, not built: other kinds of request, and answering, erasing or refusing, over the API.

Related: [[privacy-requests]], [[api-privacy-routes]], [[api-dry-run]]
