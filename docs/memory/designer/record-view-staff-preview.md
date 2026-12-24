---
name: record-view-staff-preview
description: Staff see a record that is not live (draft, future date) on its record page: who, the "not live" strip, noindex, no cache, "View on the page" (#12788)
module: widgets
---

## Who sees a record the record view's filters keep out?
- Owner (2026-12-01): a signed-in person who may edit the form's records sees it on its designed record page, marked not live; a draft is checked as it will look before it is published (`workflow/decisions-made-product-132.md`).
- The right is the Submitted Form screen's: a manager or above, or a user who manages forms and may edit the form's folder (`pg_sw_can_edit_submitted_forms()`), on a page view of their own (`pg_sw_edit_chips_on()`: no search index, SEO pass, canvas or e-mail).
- Everyone else, a signed-in member without the right included, gets the not-found answer as for an unknown record (404 + noindex).

## What decides it?
- `pg_sw_record_filter_state()` says how the record stands: `pass`, `rows` (the rows fail the filters, or the record is not Complete on a public view), `closed` (missing field, unknown operator, a value from the address), `error` (failed query), `none`. Kept per request; `pg_sw_record_passes_filters()` is its `pass`.
- `pg_sw_record_staff_preview($state, $signed_in, $may_edit)` (pure): only `rows`, signed in, with the right; `$may_edit` may be a callable, asked last, so a visitor's request reads nothing more.
- `pg_sw_record_view_answer()` (pure) gives `visible` and `staff_preview`; the widget, `pg_sw_record_comment_context()` and the pretty address (`pg_sw_route_record_address()`, via `pg_sw_record_route_keeps()`) read it.

## What stays closed?
- A page closed for another reason: `closed`, `error`, no reference code, the access setting (`submitter_only`, `logged_in`), the page's own folder.
- The head: `visible` stays false (no comments form, watchers, `seo.php` canonical); `get_page_content.php` (`$pg_sw_form_item_staff`) prints robots noindex, nofollow and no canonical, Open Graph, Twitter card, description or article facts; the title is the record's.
- A list page's 301, an old name's redirect, the feed, the sitemap, the site search and e-mail pages: unchanged.
- The view is not counted (`pg_sw_record_view_seen()` is skipped).

## What does the page send?
- 200, `X-Robots-Tag: noindex, nofollow`, `Cache-Control: private, no-store` (`pg_sw_record_staff_preview_headers()`), and `pg_page_cache_personal('record_staff_preview')`: the page cache neither keeps nor serves it. `get_page.php` calls `pg_sw_record_staff_preview_inject()` before `pg_page_cache_apply()`.
- The strip, right after `<body>`, outside the design's tree, in the page flow (never over the editor toolbar): "This record is not live. Only staff who may edit it see this page."
- Its links: "Edit record", the designer on the record with "Edit content here" on, then "Open the record" (the panel's edit screen, back to the page); only the panel's screen as "Edit record" where the person may not change the page in the designer (`record-write-site-link.md`).
- Own colours, light and a `[data-bs-theme="dark"]` variant; right padding clears the editor's button box, fixed top right.

## What does the panel show?
- Submitted Form screen (`edit_submitted_form.php`), Summary card: "View on the page" (new tab) beside "Workspace", only for a record that is not live (`rows`) whose form has a designed record page (`pg_ap_record_page()`). A live record gets no button, as before.

## What does the API say?
- Unchanged: a record that is not live keeps `preview_kind` `panel` (`api/api-form-record-view.md`).

Tests: `tests/record_view_staff_preview_test.php`.

Related: docs/memory/designer/record-view-filters.md, docs/memory/api/api-form-record-view.md, docs/memory/workflow/decisions-made-product-132.md
