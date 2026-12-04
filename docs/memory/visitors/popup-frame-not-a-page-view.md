---
name: popup-frame-not-a-page-view
description: A page framed by a pop-up (Auto Dialogs) is no visit and no page view (#13248, fixes #13226): the pg_popup=1 marker, Sec-Fetch-Dest, why the page cache beacon never sees it
module: seo
---

## What is not counted?
- A page of the site that a pop-up frames: `get_page.php` skips `init_tracking()` and `update_visitor_page_data()` when `pg_request_is_popup_frame($_GET, $_SERVER)` (`includes/fn/seo.php`) is true, beside the panel preview skip.
- The pop-up's own shown / closed / taken counts (`auto-dialog-counts.md`) say how often it was seen; the record view counter is unchanged.
- Symptom before: every visitor shown such a pop-up added a page view to the framed page and opened a visit (#13226).

## What is the marker?
- `software.popup_frame_url()` in `frontend.src.js` and the hand-patched `frontend.min.js` adds `pg_popup=1` to a same-origin address before `show_auto_dialog()` frames it; another site's address is unchanged.
- It counts only with `Sec-Fetch-Dest: iframe`, or with no such header (older browsers are taken at the marker). A copied address opened in a tab sends `document` and is counted; a link followed inside the pop-up carries no marker and is counted.
- Why not the header alone: any embed of the site in a frame would stop counting. Why not the query alone: a copied address could carry it.

## What about the page cache beacon?
- An address with a query is never stored or answered from the file cache (`pg_page_cache_decide()` reason `query`), so a framed page is always drawn by `get_page.php` and has no beacon; `page_view.php` needs no check.

## Tested?
- `tests/popup_frame_not_a_visit_test.php` (the decision, the `get_page.php` lines, the cache gate), `tests/auto_dialog_script_test.php` (the framed address in both scripts under Node).
