---
name: api-if-match
description: If-Match on an update of the external API: 412 precondition_failed when the record changed since, which updates honour it (GET twin), how the tag is read; two updates of one record wait for each other
---

## What does If-Match do on an update?
- An update sent with `If-Match` is refused with 412 `precondition_failed` (usual error envelope, nothing written) when the record no longer answers with that tag. Without the header nothing changes: the later write stands, as before.
- `*` matches any record that exists. Several tags may be sent comma-separated; one match is enough. `W/` is ignored on both sides, as for `If-None-Match`.
- No record (the GET answers anything but 200 or 5xx): nothing matches, `*` included, so the answer is 412 (RFC 9110 13.1.1).
- Architect (2026-12-19, agent channel note 39): when the inner read answers 5xx, the update answers that status and error object as it was, not 412; 412 only when the tag differs or there is no record. Decision: `api_if_match_status()`; `api_current_read()` gives status, body and tag.

## Which updates honour it?
- An update is a route reached by PATCH or PUT (its own method or `also_accepts`). It honours `If-Match` only when a GET route has the same `path` (`api_update_get_twin()`). A `'binary' => true` GET (a file download) is no twin: its tag is not the JSON tag and its handler sends the file itself. Elsewhere the header is ignored.
- Counted on 2026-11-17: 37 of the 40 core updates; 57 of 67 with ERP, Workspace and Translate on. Without a twin: `calendars.update`, `content_review.update`, `menus.items.update`, several workspace updates.
- The OpenAPI document lists the `If-Match` header and a 412 answer only on the updates that honour it (`api_openapi_build()`). The MCP tools are unchanged: MCP runs its own dispatch and sends no `If-Match`.

## Which tag is compared?
- The one the GET of the same path answers this caller in full: no query, no `fields=`. `api_current_read()` (and `api_current_etag()` on it) runs the GET handler inside the update request with method GET and an empty input. `api_send_capture()` makes `api_send()` throw its answer (`ApiAnswerCaptured`) before anything is printed, sent or logged.
- Then method, input, body keys, route, the headers the handler added (`api_extra_headers()`) and the capture as it was are put back, also when the handler throws (`api-conditional-discovery-hunt.md`). The tag is `api_etag_of_json()`, the same function `api_send()` uses for the ETag header.

## When is it checked?
- In `api_run()` right before the handler: after the scope check, validation, the dry-run offer and the idempotency replay. A retry of a change that went through therefore gets its first answer, not a 412. A dry run is checked too.
- The read and the update stand under the record's lock (below). A save on a panel screen between them is not caught; the Conventions text (topic ETag and If-Match) says so.

## What do two updates of one record at the same moment do? (#PRNO)
- They wait for each other, over REST and MCP: `api_update_lock()` before the If-Match check, one `GET_LOCK()` named by the path with this call's values (`api_update_lock_key()`), given back at the request's end; after ten seconds the update goes on without it.
- Symptom fixed: two applications (or one assistant's two parallel calls) each corrected another field, both were answered 200 and one correction was gone, in 9 to 17 of 20 tries. The handlers of memory records, plan entries, contact groups, auto dialogs and campaign profiles read the row and write all its columns back.
- Tasks, channels, campaigns, products, offers, pages, calendar events and saved replies write only what was sent; notes answer 409. An update with no record in its path (`/storefront/customer`) takes no lock.

## Where is it tested?
- `tests/api_if_match_test.php`: the lock's name and place, the comparison, the twin, the router decision, the status decision (5xx passes through), and the run through the real `response.php` in a process of its own (`tests/helpers/api_if_match_run.php`). Code: `includes/api/preconditions.php`.
