---
name: workspace-page-search-access
description: A page not open to everyone in the change catalogue: read_record says so, a proposed noindex/sitemap is refused, and the noindex row reads "Search engines: Open → Closed" (bug #15771)
---

## What was wrong?
- Asked about SEO, an assistant proposed "Closed to search engines: No → Yes" for account pages (my account, profile, sign out…) in folders for signed-in people only: a crawler never reads them, so each card changed nothing. The negative label over No → Yes was also read as opening the pages (bug #15771).

## What does the assistant read about a page's access?
- `read_record` for a page (`ws_ai_record_present()` in `ai.php`) adds `ws_ai_page_open_to()`: `open_to: everyone`, or the folder's access type (`registration`, `membership`, `private`, `guest`) with `search_engines`: the sentence below and "Propose none of its search engine fields".
- The access type is `ws_change_page_access()` (changes.php): `get_access_control_type()` of the page's folder, or of `folder_id` when the same proposal moves it.
- The SEO structure and accessibility passes already render public folders only (`platform/background-render.md`), so `read_report seo_issues` lists no structure or link finding of a closed page. Its title and description findings are listed, as the page's own SEO panel shows them (`api/api-seo-issues-list.md`).

## Which proposals are refused?
- `ws_change_check()` for a page ends on `ws_change_page_search_refusal()`: any of `ws_change_page_search_fields()` (noindex, sitemap, nofollow, canonical_url, noarchive, max_snippet) on a page whose access is not `public` answers "This page is not open to visitors, so search engines cannot read it." It runs at proposal time (no card), at apply, in bulk, flows, scheduled changes and the record drawer.

## How does the noindex row read?
- Label "Search engines", values from `ws_change_bool_words()`: on is "Closed", off is "Open". Every `ws_change_show()` caller uses it (the card, the decision's sentence, the Compare dialog, the API's `*_shown`), and the record drawer's choice takes the same words (`ws_quick_edit_field_meta()` labels, `saValueInput()` in workspace.js).
- Every other switch keeps Yes / No; no other bool label of the catalogue is a negative (`tests/workspace_page_search_access_test.php` holds it).
