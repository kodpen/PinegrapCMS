---
name: bug-hunt-areas-find-and-replace
description: Bug hunt of the panel's Find & Replace screen (find_and_replace.php, 2026-12-06, PR #13975): five faults fixed, what was read clean, what was left
module: text_search
---

## What was the area?
- `find_and_replace.php` (screen, table definitions, writes), the `text_search` helpers and `pg_tree_search_save_*()`, with `tests/find_replace_rules_test.php`, `find_replace_results_test.php`, `capital_i_search_test.php`.

## What did it fix? (PR #13975)
- Page Styles searched and rewrote a visual design's `style_code`, which the designer draws from the tree on every save: the replace was lost on the next save, and the row's link (Edit Custom Style) refused the design. Visual designs are left out (`base_where`).
- A changed submission kept its old Last Modified and a collection item got no revision, so its History could not undo the replace. Now `forms.last_modified_*` once per submission and `pg_record_revision_before()` / `_after()` (source `edit`) around the writes.
- The success message counted each changed field row of a submission as an item; Find counts submissions. Now one per submission (`pg_find_replace_record_ids()`).
- A shared component rewritten here wrote no audit line, while every designer save of one does. `pg_tree_search_save_component()` now writes `update`.
- With a regular expression the Context snippet marked the first copy of the matched text, not where the pattern matched (a lookbehind: "(?<=b)a" in "a ba"). `pg_find_replace_first_match()` places it from the match.

## What was left, and why?
- Translate on save is not run for the products, groups and pages a replace changes: bulk edits are left out on purpose (`core/content-translation-owner-save-jobs.md`).
- A shared component open in the designer is not held as a page is (no component lock exists): the editor's next save writes over the replace. Small; no issue opened.

## What was read clean?
- The scope (only known keys, none is none), CSRF, SQL (tables and columns from the definitions only, the term bound), `dregion` administrator-only, binned pages and products, the page lock for designer pages, the column limits (only the two 100-character Short Descriptions are not LONGTEXT), literal replacements in plain mode, the Turkish i in count, replace and row filter, the empty-match refusals, the page revision and SEO marks, file and signature rows (empty `data`).

## How was it checked?
- Unit tests, each red before its fix: new cases in `tests/find_replace_rules_test.php`. No browser run; the screen's look did not change.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/platform/find-and-replace-architecture.md, docs/memory/ui/find-and-replace-results.md
