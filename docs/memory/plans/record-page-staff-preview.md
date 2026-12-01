---
name: record-page-staff-preview
description: Plan (owner 2026-12-01): signed-in staff who may edit a form's records see a record that is not live on its designed page, marked "not live"; one step, RP1
priority: 6
---

## What is asked?
- A record a designed record view's filters keep out (a draft, a future date) is shown on its page to nobody, staff included (`designer/record-view-filters.md`, "No editor bypass on a public page"). A draft post could be checked only in the panel, without the design.
- Owner (2026-12-01, agent channel poll 10): "Evet, personel görsün". Decision: `workflow/decisions-made-product-132.md`.

## Which rule holds after it?
- A signed-in person who may edit that record in the panel (the right the Submitted Form screen's "Edit" asks, the form's folder rule with it) sees it on its designed record page, with a mark that it is not live.
- Everyone else, signed in or not, gets what they get today: the not-found path, the same bytes as for an unknown record.

## What must it never do?
- Open by an address alone: no token, no `?preview=`, nothing that works without the session and the right.
- Change what a visitor, a crawler, the feed, the sitemap, the site search, a list, a list page's 301 or an e-mail page get.
- Open a page closed for another reason: a `missing`, `invalid` or `address` closure, a failed query, an incomplete record without a reference code, the page's own folder access. Only a record the filter rows keep out is shown.
- Be kept in or served from the page cache.

## RP1 (M): the staff view of a record that is not live
- One pure decision, `pg_sw_record_staff_preview()` (in the module that holds `pg_sw_record_passes_filters()`): the check failed by its rows alone, a person is signed in, and that person may edit the record. Kept per request.
- Renderer: with it true an outside `?r=` and the pretty address (`pg_sw_route_record_address()`) show the record. The answer is 200, `X-Robots-Tag: noindex, nofollow`, `Cache-Control: private, no-store`.
- Head: `pg_sw_record_comment_context()['visible']` stays false, so no canonical, OG, JSON-LD, comments form or watchers; the title is the record's. A second key, `staff_preview`, says why the body is drawn.
- The mark: one strip at the top of the page body, outside the design's tree: "This record is not live. Only staff who may edit it see this page." and the link "Edit record" (the panel's edit screen). `lang()` texts, inline styles that hold on any design, light and dark; it does not cover the editor toolbar over the page (`ui/site-page-toolbar-theme.md`).
- The panel: the Submitted Form screen of a record that is not live and has a designed record page gains the button "View on the page" (new tab) beside its others; a live record keeps "View" as today.
- The API is not changed: `preview_url` of a record that is not live stays the panel's screen (`preview_kind` `panel`, issue #12724), since that address asks for the sign-in and the page answers not-found without it.
- Tests (red first): the decision by each case above (visitor, signed-in without the right, with the right; rows, missing, invalid, address, failed query); the head's keys; the route for a filtered-out name with and without the right; `tests/record_view_filters_test.php` keeps passing unchanged for a visitor.
- Sandbox (a public page, no unit test reaches the session): a draft and a future-dated blog record opened as the admin, as a signed-in member without the right and signed out, by `?r=` and by the pretty address; the response headers; a second request signed out right after the staff one (the cache); `?rss=true` and `sitemap.xml` unchanged; 1,440 and 390 px.
- Memory: `designer/record-view-filters.md` ("No editor bypass" becomes the rule above), a new `designer/record-view-staff-preview.md`, `api/api-form-record-view.md`'s last line.
- After issue #12724's PR has landed (both touch `api-form-record-view.md`); one worker, one PR.

## Close-out
- The architect deletes this file once RP1 has landed.

Related: docs/memory/designer/record-view-filters.md, docs/memory/api/api-form-record-view.md
