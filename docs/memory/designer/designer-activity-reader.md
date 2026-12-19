---
name: designer-activity-reader
description: The reader behind the designer's History "Activity" tab (AC2, #11599): which rows become events, their sentences, the cursor and pages of fifty, who sees which event, the panel action
module: designer_activity
---

## What does the reader do?
- `pg_designer_activity_read($style_id, $user, $before)` turns rows a design already leaves into one list of events, newest first, fifty at a time (`PG_DESIGNER_ACTIVITY_PAGE`). No table or column of its own. Module loaded on demand, not by `functions.php`.
- Panel action `designer` / `activity_list` (`style_id`, `before`, and the tab's choosers `person`, `page`, `kind`, `designer-activity-tab.md`): answers `events`, `more`, `next`. Open to the content roles too (allow-list in `includes/panel/designer.php`), clean for the page cache.

## Which rows become events?
- `revision`: `page_revisions` of the design's pages (and `style_id` the design), kind `version`, action the source (`publish`, `restore`, `import`, `ai`, `bundle`; an unknown label reads `publish`). A version written by applying a content change is `applied`, with `editor` named by `pg_page_revisions_editor()`. Carries `page_id` and `revision_no` for Compare.
- `audit`: `audit_log` type `page` `recycle`, `restore` (by the ids of the design's pages, live or deleted for good) and `delete` (by `"page_style":"<id>"` in `before_json`); kind `page`, actions `page_<action>`.
- Type `file` of a design file (`files.design = 1`, or a delete line whose row had it): kind `file`, `file_create`, `_update`, `_delete`, `_recycle`, `_restore`; in every design's list. Name: the line's `label`.
- Query rules and parked page names: `designer-activity-hunt.md`.
- `link` / `revoke`: `prototype_links` made (`created_at`, `created_by`) and revoked (`revoked_at`, `revoked_by`); kind `share`, named by the start page.
- `verdict`: `prototype_verdicts`, `approved` or `changes_requested`; `comment`: the first comment of a thread (`parent_id = 0`). Kind `share`.
- Also from `audit_log` since AC5: a page taken off the site or put on it, the design's own lines and a copy's, shared components (`designer-activity-audit-trail.md`). Not read: the Site Log (`designer-activity-writers.md`).

## What does an event hold?
- `key`, `at`, `kind`, `action`, `sentence`, `name`, `who`, `user_id`, `page_id`, `revision_no`, `before_no`, `editor`.
- `before_no`: n-1, or 0 for the first and for the oldest kept version (retention trimmed n-1). Never the values before and after.
- `sentence` is plain text after the person's name ("published Home"), from `pg_designer_activity_sentence()`, translated; '' for an action it does not know. The tab escapes it.
- `who`: the user row of the stored id (`pg_designer_activity_who()`), "A removed user" when the id finds none; the trail's own `username` column is never read. A guest's answer names the typed name, "The customer" when empty or erased (`{name}`).

## How does paging work?
- Order: time, then store name, then row id, all descending. The cursor is `<time>:<store>:<id>` of the last event; `pg_designer_activity_after_sql()` gives each store's rows after it, so many events in one second are neither lost nor repeated. Each store reads 51 rows; `pg_designer_activity_merge()` cuts to fifty and says `more`.
- Rights are applied after that cut, so `pg_designer_activity_fill()` reads on from the cursor (ten reads at most) until fifty visible events or the end (#11762: a content editor got empty pages before).

## Who sees what?
- Designer roles: every event. A content editor: only kinds `version` and `page` of pages they may edit (a binned or deleted page by its line's folder), `pg_designer_activity_visible()`; verdicts and comments are not read for them (#11762).

## Tests?
- `tests/designer_activity_test.php`: cursor, SQL bound, merge and a walk over every page, sentences, the person, each store's event, rights. SQL only on a database.

Related: docs/memory/designer/designer-activity-writers.md, docs/memory/designer/designer-activity-audit-trail.md, docs/memory/designer/page-revisions-history-panel.md
