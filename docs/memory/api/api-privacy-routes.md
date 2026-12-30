---
name: api-privacy-routes
description: The privacy API: GET /privacy/inventory, /privacy/requests, /privacy/requests/{id} (privacy:read), and POST /privacy/requests (privacy:write), which opens an erasure request; views, cursor, steps
---

## What do the routes answer?
- (KV6, #10897, P12) `includes/api/resources/privacy.php`. Three reads and one write, which only opens a request. Answering, erasing and refusing stay in the Privacy centre, where a person confirms them.
- `GET /privacy/inventory` (`PrivacyInventory`): `site_country`, `lines` (one per `pg_privacy_inventory()` table: categories, subjects, ground and retention each as `{key, label}` with the English label, `records` and `people` from `pg_privacy_inventory_counts()`, null when not known) and `transfers` (`pg_privacy_transfers_live()`: service, country, data as `{key, label}`, personal, abroad, `state_unknown`). Not paged.
- `GET /privacy/requests` (`PrivacyRequest`): views open (default), ending, answered, all through `pg_privacy_request_view_where()`, so rows with `received_at > 0`: a form's request once its link was opened. Newest first by id with the cursor, limit 1-250. No `message` or `answer`; `days_left` only while open.
- `GET /privacy/requests/{id}` (`PrivacyRequestDetail`): `pg_privacy_request_get()` (unproven is 404) plus `message`, `answer` and `steps`: action, at, `user_id`, `user_name` and the kind, status and result of each audit line's `after_json`.
- Both request routes answer 503 `service_unavailable` before the `privacy_requests` table exists, never an empty list.

## What does POST /privacy/requests do?
- Opens an erasure request a person then decides. Body: `email` (required), `name`, `message`, `received_on` (Y-m-d, not in the future), `kind` (`erasure` only, another is 422 on `kind`).
- `pg_privacy_request_add()` with source `api`, as eBay's notice does; `created_by` and `verified_at` 0, so Send refuses until staff ticks "I checked who asks". One bell line `privacy_request` (`order_total` `api`, "An application sent an erasure request"); no mail, no proof link.
- An open erasure request for the same address, whatever its source, is answered with 200 and nothing is written or rung, in a rehearsal too; a new one answers 201. The address is compared by `pg_email_address_sql()` (a look-alike with an accent is somebody else), under a named lock, so two calls at once open one. The answer is the list's `PrivacyRequest`.

## What never goes out?
- Architect (2026-11-21, agent channel message 11219): no route carries the proof link or its hash, the prepared export file or a link to it, or an IP; a step names its actor by user id and name only.

## Who may call them?
- Architect (2026-11-21, agent channel message 11219): a group Privacy, `privacy:read`, in `api_scope_groups()`, ceiling roles 0-2 in `api_owner_scopes()`. Not `customers:read`: a role-3 owner with the contacts right must not read requests (403 `insufficient_scope`).
- Architect (2026-12-30): `privacy:write` is the group's write, the same ceiling; in no OAuth preset and not in `api_plugin_writes()`, so a key holds it only when an administrator ticks it.
- `privacy:read`: off in the five OAuth presets, on in All; in `api_assistant_scopes_left_out()`, so neither an assistant's key nor the plugin reads hold it.
- MCP tools by the route rule: `privacy_inventory`, `privacy_requests`, `privacy_request`, each saying read only; the POST's says it opens a request and erases nothing. Long text sits in the routes' `details` key (the 600-character tool budget).

## Why do the steps have their own query?
- When KV6 was written it selected `actor_name`, which `audit_log` lacks; #10894 fixed it (`user_id, username`). The API keeps its own `api_privacy_request_steps_sql()`, which also adds each line's kind, status and result.

## Tested?
- `tests/api_privacy_test.php`: labels, null counts, the views' SQL and cursor, the list without text, the steps without address, the 503s, the role-3 403, the assistant lists. `tests/api_privacy_request_open_test.php` runs the POST's handler over SQLite; the POST was also called on a sandbox.

Related: [[privacy-requests]], [[privacy-inventory]], [[api-endpoint-rules]]
