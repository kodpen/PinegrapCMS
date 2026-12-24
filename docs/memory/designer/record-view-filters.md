---
name: record-view-filters
description: form_item_view filters (opt-in record visibility, e.g. Status = Published): where they apply, fail-closed cases, the e-mail bypass, viewer_filter lists without feed or sitemap (#1194)
---

## Why does a record view have filters?
- A public `form_item_view` showed any record of its form by `?r=` or pretty address: drafts (office-use `status` field) leaked into the page, head tags, `?rss=true` and the sitemap.
- It now takes the list widget's `filters` (same shape and SQL, `pg_sw_form_list_filter_sql()`). Opt-in: no `filters` or an empty list behaves as before.

## Where do the filters apply?
- One check, `pg_sw_record_passes_filters()`: own `COUNT(*)` (standard-field joins use fixed aliases), kept per request. Strict (`pg_sw_record_filter_clause(..., true)` → `closed`): a failed query, a field the form lacks (`missing`) or an operator outside the list (`invalid`) shows no record; a list closes on the last two (`form-list-filters-fail-closed.md`). Operators are the English constants, never `lang()`.
- Shown by another live page: sent there (`record-view-moved-record.md`).
- Renderer: an outside `?r=` takes the not-found path (404 + noindex).
- `pg_sw_record_comment_context()['visible']`: title, description, OG, canonical, JSON-LD, comments, watchers, `seo.php` breadcrumbs.
- `pg_sw_route_record_address()`: a filtered-out name leaves `?r=` empty; no 301 from a list page to it.
- A list page's `/<list>/<name>` 301s only into a public record view (`pg_sw_form_widget_public()`) on a page whose private/membership folder the visitor may open (`check_view_access(…, true)`: registration and guest folders pass, anyone may sign up; it runs before `get_page.php`'s folder check). Otherwise it answers like an unknown name, else the 301 leaks draft names.
- Feeds: the record page applies its own; a list's feed, the sitemap and the search index (`designer-records-site-search.md`) use `pg_sw_list_record_filter_clause()` (detail page's filters, then the list's).
- Canvas preview, SEO pass (`pg_seo_widget_record_query()`): the newest record that passes; none → not-found, SEO skips the page.
- Editor: Filters section in the record-view panel (`_swFormListFiltersHtml()` with a note, same `.sd-sw-filter` handlers). An unknown field or operator shows "(incompatible — choose again)".
- The `url parameter` dynamic value is list-only (`form-list-url-filters.md`): not offered here; a record view carrying one is closed (`address`).

## What must the operator do?
- Filters belong to the widget, not the form. Every public list and every other public record view of the form, on any page, needs the same filter: a pretty name resolves on any page whose first record view shows the form, and head/feed read only that widget. E-mail pages can carry it (the bypass below).

## What closes the page?
- Renaming/deleting the filtered field, renaming the option value, or pointing the widget at another form whose fields the rows do not name: every record 404s, feed and sitemap drop them. Rows are kept on a form change (same-named fields stay valid); the panel flags the rest.
- A list switched to a record view keeps `filters` (live) and `viewer_filter` (inert, `pg_sw_form_widget_public()`).

## What is left out on purpose?
- E-mail bypass only for a server-named record: `email_record_id` in the renderer, `pg_sw_record_filter_bypass($email, $form_id)` in the context. `?r=<draft>&email=true` is still filtered.
- Not for the comment watcher mail: no watcher is mailed a record the view answers 404 (#15370, [[comments-watcher-mail]]).
- Staff who may edit it see it marked not live (`record-view-staff-preview.md`).
- A public record view shows Complete records (`record-view-complete-only.md`).
- Legacy layer and API unchanged.

## What changed for lists?
- `pg_sw_form_widget_public($cfg)`: public access, no `viewer_filter`. A viewer-filtered list gets no public feed and no sitemap records (legacy parity).

Tests: `tests/record_view_filters_test.php`; live: `?r=` (+`&email=true`), pretty address, `?rss=true`, `sitemap.xml`.
