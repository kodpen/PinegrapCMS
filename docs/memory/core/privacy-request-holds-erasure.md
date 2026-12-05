---
name: privacy-request-holds-erasure
description: An open privacy request holds a person's erasure (owner, poll 28): status request of pg_privacy_erase(), the erase screen's links, Erase and send, the passive contacts skip; unproven requests deleted
module: privacy
---

## What is decided?
- Owner (2026-12-02, agent channel poll 28, `workflow/decisions-made-product-142.md`): "Önce başvuru yanıtlansın". A person with an open privacy request is not erased from Contacts › Personal data erasure; the request is answered or refused first. An erasure request is done from its Answer tab with "Erase and send".
- Before (PC5): the erasure left the request open, unanswerable, its reminders going on.

## Which requests hold it?
- One reader, `pg_privacy_erase_open_requests($scope, $except)` (`includes/fn/privacy.php`, query `pg_privacy_erase_open_requests_query()`): the rows the `privacy_requests` erase entry finds for the person (`request_ids`, `contact_ids`, `user_ids`, `emails`) with `status = 'open'` and `received_at > 0`, less the request `$except` names, soonest due first.
- With a request let through (always an erasure request) the person's other erasure requests do not hold it: `core/privacy-erasure-requests-answered-together.md`.
- An unproven request (`received_at` 0) holds nothing back: anybody can type an address into the site's form.

## Where does it hold?
- The engine: `pg_privacy_erase($input, $operator, $apply, $let_through)` answers status `request` with `requests` after the role and self checks, on the dry run and the apply, so no door erases past it.
- "Erase and send": `pg_privacy_request_send()` and the gather pass their own request as `$let_through`. Another open request that is not an erasure request: Gather stops with the look's warning and the same links, "Erase and send" is not printed, Send answers `request`; Refuse still works.
- Erase screen (`privacy_erase.php`): the warning "This person has an open privacy request. Answer or refuse it first, then erase." with each request as a link to `privacy_centre.php?view=requests&request=<id>&tab=answer`: the kind, "Received <day>", its due pill (`pg_privacy_request_open_links()`). No Erase card; "Export this person's data" stays in the side card.
- Retention: the passive contacts rule (`entries` null) skips such a person, reason `request` ("Open privacy request") in `pg_privacy_rule_skip_reasons()`, after `booking`, before `active`. The other rules do not ask: they never erase a person.

## Is there another hold?
- A live download link not yet used holds the erasure too, status `link` right after `request`: `core/privacy-erase-after-information-answer.md`.

## What does the erasure do to the requests?
- The entry counts and anonymises proven rows only (its `where` key, `(received_at > 0)`, read by `pg_privacy_erase_run()`): answered, refused and the one let through, as before.
- Unproven rows are deleted after the apply (`_pg_privacy_erase_unproven_requests()`), not listed: a proof link pressed later opens no request without an address and answers as a swept one does. With nothing else found the erasure does not run and the 7-day sweep takes the row.

## Tests and sandbox?
- `tests/privacy_erase_test.php` (the reader, the status, the deletion, the screen), `tests/privacy_request_answer_test.php` (the stop, the links, the request let through), `tests/privacy_retention_test.php` (the skip and its place).
- Sandbox 2026-12-02, 1440 and 375 px, light and dark: two open requests, the link to the Answer tab, the hold gone once one was answered, an unproven request deleted with its contact. "Erase and send" stopped at the mail (no mail server): nothing was erased.

Related: docs/memory/core/privacy-erasure-requests-answered-together.md, docs/memory/core/personal-data-erasure.md, docs/memory/core/privacy-requests.md, docs/memory/core/privacy-request-answer.md, docs/memory/core/privacy-rules-card.md
