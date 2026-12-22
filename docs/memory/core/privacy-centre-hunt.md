---
name: privacy-centre-hunt
description: Bug hunt of Contacts › Privacy centre (2026-12-11, #14994): six faults fixed in the request drawer, the request list and the Retention rules card; what read clean, what was left
module: privacy_requests
---

## What was the area?
- `privacy_centre.php` (Data inventory, Retention rules), `includes/privacy_centre_requests.php` (Data requests and the request's drawer), `includes/fn/privacy_requests.php`, `includes/fn/privacy_centre.php`. Opened on the sandbox at 1,440 and 390 px, light and dark: no request, one of every kind and status, an overdue one, the longest name and address, a failed send, a refused rules save, a dry run.

## What did it fix? (#14994, tests/privacy_centre_hunt_test.php)
- An erasure's gather counted the request being answered among "what the law keeps": every erasure answer said "We have erased your personal data", also to a person the site knew nothing else about, and Gather never said "No record of this person". `pg_privacy_request_gather_lists($mode, $raw, $own)` leaves `$own` rows (1, the request) out of `privacy_requests`; the person's earlier requests are still listed.
- A send or refusal that failed (no mail, a hold) brought the drawer back with the kind's template and an empty reason: what staff wrote is kept for one drawing (`$_SESSION['pg_privacy_request_draft']`, `pg_privacy_request_draft()`).
- The screen's error or notice printed under the drawer's backdrop when the drawer opened with the screen: it now leads the drawer's body (`$messages` of `_pg_privacy_request_drawer_frame()`).
- "N requests end within 7 days" (`filter=ending`) showed no filter segment current: Open stays current (`pg_privacy_request_filters()`).
- A closed request's "Handled by" was empty when nobody was assigned or the handler is no longer a manager: the name whatever the role, else "–".
- Retention rules: a save the bounds refused came back with the saved values (the switch off again, the old period): what was typed is kept for one drawing (`typed` of `pg_privacy_centre_rules_card()`). The error "Enter a period within the bounds shown" named bounds a row gives only to a screen reader: it ends in the range (`pg_privacy_centre_rule_error()`).

## What read clean?
- The inventory's both tables and the transfers card at 390 px; the views' segment and the open count; the list empty ("No records found") and full, long names wrapping on the phone; the Answer steps before and after the check; a closed request's Answer tab; the dry run card and the yes.

## What was left?
- "{var:1} requests end within 7 days" counts overdue requests too and says "1 requests" for one: wording only.
- The add drawer's server errors (a future day) come back with the drawer closed and the fields empty; the browser's own `max` and `required` stop both first.

## What did the second hunt read? (2026-12-22)
- The engine and the doors behind the screen: `includes/fn/privacy.php`, `privacy_export.php`, `privacy_request_link.php`, `privacy_request_form.php`, `privacy_retention.php` and `includes/api/resources/privacy.php`.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/core/privacy-centre-screen.md, docs/memory/core/privacy-request-answer.md, docs/memory/core/privacy-retention-rules.md
