---
name: privacy-rule-listed-record
description: Retention rules and a form record on a public page: kept while the site lists that record, whoever wrote it; an ended advert goes at the next pass; the one measure, the contacts rule
module: privacy_still_running
---

## Is a member's advert deleted while it is on the site?
- Architect (2027-01-01): a member's public record is kept as long as the site lists it; off the list it goes at the next pass (#24282). Before, an advert still listed went once its form's period was over.
- The passive contacts rule leaves its sender alone for as long (skip `shown`).

## What is "listed"?
- One function, `pg_privacy_form_on_site($form_page_id, $form_id)`: a list or record page that is not private, a draft or in the recycle bin, whose own filters let the record through now (`pg_sw_record_filter_state()`, classic lists too). Without a record it asks for the form.
- A filter that compares with the viewer makes the page nobody's list; one that reads the address is left out. A filter that cannot be read takes nothing off the list: in doubt the record stays.
- A topic other people answered stays whole while listed; `erased-member-topic-stays.md` holds once it is not.

## And the team's own record?
- Kept while its form is on the site, listed or not: what the team takes off for a while is a draft.

## When does a record off the list still stay?
- When it was changed or answered inside the period (`active`): an advert sent back yesterday for a correction is being worked on. One that ended by its date goes at the next pass.

Tests: `tests/privacy_still_running_test.php`.

Related: docs/memory/core/privacy-still-running.md, docs/memory/designer/town-job-board-hunt.md
