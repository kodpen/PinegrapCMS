---
name: held-file-schema-text-rows
description: A bug hunt's fix may change the text of its own route's row in includes/api/schema.php beside other open PRs without the architect's word; what still asks; what was allowed on 2026-12-22
---

## May a fix change `includes/api/schema.php` while other PRs hold it?
- Architect (2026-12-22): yes, without asking, when all of these hold:
  - it changes only the text (`summary`, `description`, `details`) of the row of the route it fixes, inside `api_schema()`;
  - `git merge-tree` merges the file clean with every open head that touches it;
  - its PR body names those PRs.
- From 2026-12-28 the rest of a route's own entry (a parameter, a new route row) and a function no holder is in go the same way, as `held-file-registry-rows.md` says; a reordering is asked of the architect.
- Two fixes on the same route's row go one after the other.

## Why?
- Every fix of the Site API corrects the sentence that describes its route, so each hunt's PRs meet in this one file. On 2026-12-22 eight PRs of the hunts were open in it at once, each on a row of its own, the two nearest 60 lines apart, and all merged clean; asking for each cost a round and found nothing.
- The file is one long array: two PRs clash only on the same or the next line, and `git merge-tree` shows that before anybody waits.

## What was allowed that day?
- Side by side: #17761 (the `customers.journey` row), #17770, #17792 and #17726, beside #17700, #17705, #17709 and #17738.
- #17697's API half beside the same four: in `includes/api/resources/leads.php` only `api_lead_journey_entry_present()` and `api_lead_journey_entry_schema()`, in the schema only the `details` of the `customers.journey` row, in the test only `test_api_leads_journey_entries()`.
- In `includes/erp/accounts.php`, beside #17699 (its hunks are in `erp_contact_summary()`): the fix of the contact search, in `erp_contact_search()` and its heading comment only.

Related: docs/memory/workflow/held-file-registry-rows.md, docs/memory/workflow/held-file-hunt-fixes.md, docs/memory/workflow/bug-hunt.md
