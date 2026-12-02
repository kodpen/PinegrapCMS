---
name: privacy-centre-first-use-steps
description: Steps PC1 to PC3 of privacy-centre-first-use: the Retention rules view and which rules show; a request's Answer tab, list and words; the export's section
---

## PC1: how is the Retention rules view put together?
- `pg_privacy_centre_views()` (`includes/fn/privacy_requests.php`, about 1095) gains a segment between its two: Inventory, Retention rules, Requests. `privacy_centre.php?view=rules` draws `pg_privacy_centre_rules_card()` with its dry run and nothing else; the Inventory view keeps the info line, Personal data and Transfers.
- The view's toolbar has no downloads, so the form's Save is the view's fill button (quiet today beside Download Excel).
- Every link follows: the save's redirect (`privacy_centre.php`, about 80), a row's Dry run and the dry run's Close (`includes/fn/privacy_centre.php`, about 627 and 735), the rows of Site Settings › How long we keep data (`includes/fn/privacy_retention.php`, about 1655). The card keeps `id="privacy-rules"` and the dry run `#privacy_rules_dry_run`. A save's notice then stands above the card.
- Which rules show: a rule bound to a provider or a module has a row only while it is on, or while the site holds what it works on: `amazon_orders` an Amazon account in Connections or an order mapped to one, `volunteers` a volunteer. The catalogue entry says so itself (a key the card reads), so a new marketplace rule brings its own condition.
- The line about Amazon orders under the rows shows with its row. The rule engine and the inventory's retention words do not change: a rule not shown is off.
- "Each form's own period" is the look's fold with its chevron (Design examples), closed as today.
- The segment "Inventory" gets a text of its own, "Data inventory" (Turkish "Veri envanteri"): the shared "Inventory" is stock.
- Tests: `tests/privacy_centre_test.php` (the views, which rows show, the links). Opened on a sandbox at 1440 and 375 px.

## PC2: what changes on a request?
- `includes/fn/privacy_requests.php`, `includes/privacy_centre_requests.php`.
- Answer tab (`pg_privacy_request_answer_steps()`, `pg_privacy_request_answer_stepper()`): once checked, "Write the answer" is open and current; Gather is folded and its second line says what it found ("No record of this person", else the count of records and sections). A gather that stops (`refused`, `self`) stays open as today. Each step's summary carries the fold's chevron.
- Step 1 says its thing once: the staff note under the box goes, the step's line stays.
- The request's facts: "Address" reads "Proof of the address".
- The list (`pg_privacy_request_list_columns()`): Person leads and carries the link that opens the request; Kind follows.
- One Turkish word, "başvuru", for a privacy request on this screen: the segment, the tab, the public form's row, "Who asks" and the steps' lines. Where the English text is shared with another meaning (the bell's "Requests"), the Privacy centre's text gets its own; Turkish only through `php tools/tr_add.php`.
- Tests: `tests/privacy_request_answer_test.php` (the step states, Gather's line), `tests/privacy_requests_test.php` (the columns). Opened on a sandbox, wide and at 375 px; no answer is sent (no mail server there).

## PC3: what does the export gain?
- `includes/fn/privacy_export.php`, `privacy_export.php`: a section "Privacy requests" at the end of `pg_privacy_export_sections()`: kind, received, status, result, the person's text and the answer, found as the erase entry finds them (addresses, contact and user ids); an unproven row is not read.
- A person whose only record is a request is found, and an information request's gather counts the section: the prepared answer no longer says the site holds nothing.
- `includes/fn/privacy_requests.php` is not changed (PC2's file). Tests: `tests/privacy_export_test.php`. Opened on a sandbox: the export of a person with one request.

## What does every step keep?
- New texts through `lang()` and `php tools/tr_add.php`. A step fills the PR's "Screen check" and fixes what it meets on its screen.
