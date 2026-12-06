---
name: privacy-erase-after-information-answer
description: A live download link not yet used holds a person's erasure (owner, poll 48, #13111): status link of pg_privacy_erase(), what frees it, the two screens' warning, the passive contacts skip
module: privacy
---

## What is decided?
- Owner (2026-12-05, agent channel poll 48, decisions list part 165, PR #13564): while an answered information request of the person has a download link that still works and was not downloaded, the erasure waits. Not chosen: warn and erase; keep as it was.
- Before (#13111): "Erase and send" right after the information answer deleted the export file, so the link the person was just sent answered 410 before they could take their data.

## What holds and what frees it?
- `pg_privacy_erase_live_links($scope)` (`includes/fn/privacy.php`, query `pg_privacy_erase_link_requests_query()`): the person's `information` requests with status `answered`, found as the erase entry finds their requests; each with a file whose end is ahead and whose state holds.
- `pg_privacy_erase_link_holds()`: `pg_privacy_link_state()` says `active` and `downloaded_at` 0. Downloaded is what the drawer reads (the audit lines since the last `link`); no column.
- Freed by a download, the link's end (7 days at most) or "Withdraw the link" on that request. "Send a new link" starts the wait again for its own 7 days.

## Where does it hold?
- The engine: `pg_privacy_erase()` answers status `link` with `links`, after the open request's `request`, before the dry run, so no door erases past it.
- Answer tab of an erasure request: Gather shows "The person has not downloaded the copy of their data sent to them yet. Erasing waits until it is downloaded, the link ends or the link is withdrawn." with each request as a link to its Answer tab ("Not downloaded yet", "Works until …", `pg_privacy_request_link_links()`); "Erase and send" is not printed; Send answers `link`; Refuse still works.
- Personal data erasure (`privacy_erase.php`): the same sentence and links, no Erase card; "Export this person's data" stays.
- Retention: the passive contacts rule skips the person, reason `link` ("Download link not used yet"), right after `request` in `pg_privacy_rule_skip_reasons()`.

## Tests?
- `tests/privacy_erase_link_hold_test.php`: live/downloaded/ended/withdrawn/new link, the query's scope, the engine's order, the doors, the links, the skip.

Related: docs/memory/core/privacy-request-holds-erasure.md, docs/memory/core/privacy-request-export-link.md, docs/memory/core/privacy-request-answer.md
