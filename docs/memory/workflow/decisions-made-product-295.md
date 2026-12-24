---
name: decisions-made-product-295
description: Decisions made, product part 295 (2026-12-23, architect): a filter's viewer value, an erased person's shared address, the import's date order line, a new site's date order
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-294.md`.

## Does a filter's "viewer's e-mail address" value ask for a proven address? (architect, 2026-12-23, #18390)
- Yes: it extends "When does an e-mail address open a submitted form to a member?" of `decisions-made-product-291.md`. The dynamic value `viewers email address` of a list or record view filter asks the same measure in `includes/authentication.php`.
- An unproven address matches no record: "is equal to", "contains" and size comparisons find nothing; "is not equal to" and "does not contain" pass every record, the member's own too (no right comes from a match).
- It is never read as an empty value: `prepare_sql_operation()` matches every record on "contains" and every empty field on "is equal to" with one. Nor is it a fixed text somebody could write into a record.
- Every reader drawn for a visitor follows; the panel's reports and the `viewer` value do not change. No editor, text or schema change.

## What does a blank viewer value match? (architect, 2026-12-23, own task after #18390)
- Nothing, the same two directions: `viewers email address` for a signed-out visitor and a member with no address, `viewer` for a signed-out visitor. The page, its feed and the form view directory follow; the sitemap and the search index keep leaving such lists out.
- Precedent: a blank address never matches (#13977, `core/submitter-email-access.md`). The PR states the rule only (`access-findings-off-github.md`).

## Which addresses leave an erased person's ERP records? (architect, 2026-12-23, after #18320)
- Follows the owner's decision of 2026-10-26: the lines stay, the person leaves them. One rule for `erp_document_mails` and the audit trail's sending lines.
- On the person's own letter or document every address goes: a third party's in copy, and one a living account, contact or user has too. Left there, a shared address ties the renamed document to the person again; the living party's own rows are not touched.
- On anybody else's line or document only the person's own address goes; a shared one stays and is counted on the erase screen (`decisions-made-product-287.md`).
- Before: the trail kept a shared address on the person's own sending lines (`erp-audit-erased-own-address.md` of `erp/`, #18320); that line is corrected by the PR that changes it.

## Does an import say in which order it reads a date? (architect, 2026-12-23, after #18323)
- Yes. The Data tables' file import and Import Submitted Forms say in one line before saving, when the file has a date column or field, which order the site reads (05/04/2026 as an example), on every site. No option; the reader does not change (`import-cell-reader.md` of `core/`).

## In which date order does a new site start? (architect, 2026-12-23)
- Follows the owner's words of 2026-12-11 (`decisions-made-product-203.md`): everything in the chosen language. German, Spanish and French installs took `default.php`'s month-first date and 12-hour clock.
- Date order and clock belong to the language: de, es and fr start day first and 24-hour. The values stand in the language's catalogue entry, read from CLDR.
- Architect (2026-12-24): English takes its date order from the country chosen: day first, but month first in the US with its territories, Canada and the Philippines (`install-language-date-format.md`).
- Timezone, country, currency, tax and shipping stay the region's. Only a new install on the baseline path; no migration step.

Related: docs/memory/workflow/decisions-made-product-291.md, docs/memory/core/submitter-email-access.md, docs/memory/workflow/decisions-made-product-287.md, docs/memory/platform/install-region-files.md, docs/memory/core/language-first-day.md
