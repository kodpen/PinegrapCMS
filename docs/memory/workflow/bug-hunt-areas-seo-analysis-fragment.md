---
name: bug-hunt-areas-seo-analysis-fragment
description: Bug hunt of get_seo_analysis.php, the SEO analysis fragment of a record (2026-12-09): the commerce-only user's error page fixed, what read clean, what was left
---

## What was read?
- `get_seo_analysis.php` whole; in `seo.php` the checklist, run buttons, run script and fresh indicators; `pg_seo_record_panel()` and its row in `includes/fn/seo_record.php`; the gates it uses (`validate_area_access()`, `validate_ecommerce_access()`, `check_edit_access()`) and the gates of Edit Product, Edit Product Group, Products and Edit Submitted Form.

## What was fixed?
- A user role with "manage commerce" and no folder edit rights may open Products and Edit Product, but their SEO analysis came back as the site's designed error page ("Access denied", status 200) inside the Details panel and the SEO card: `validate_area_access($user, 'user')` refuses a user without any folder edit right. Removed: each kind already has its own edit screen's gate.
- The commerce gate called `validate_ecommerce_access()`, whose `output_error()` draws the same page; it is now the same check answered with the plain "Access denied." fragment and its log line.
- Pinned by `tests/seo_analysis_fragment_test.php` (no `validate_*()` or `output_error()` call in the file).

## What read clean?
- 401 without a session and 403 for a bad or list token, before anything is read (`ui/panel-load-failures.md`).
- An id sent as an array or missing, an unknown type: "Sorry, we could not find that record." A missing page leaves no log line.
- Per-record gates: page by `check_edit_access()` of its folder, record by the Edit Submitted Form gate, product and group by commerce rights. A refused viewer reaches no recalculation, so nothing is written for them.
- `read=stored` skips the recalculation only without an `action`; both run buttons send one.
- Escaping: the name, each check label, each structure finding and its detail title, the source badge and the template keys go through `h()`; scores are cast to int.
- Texts go through `lang()`; the run script's failure lines through `json_encode(lang())`.

## What was left, and why?
- Access denied and not found answer with status 200 and plain text, not an alert. The callers show any 401/403 as "session expired" (`pg_seo_load_failure_text()`), so a 403 here would mislabel the refusal; a changed answer is a change of those callers too.
- The File Manager preview (`view_folders.php`) recalculates each record it previews (no `read=stored`); it caches the answer per visit and is outside this file.
