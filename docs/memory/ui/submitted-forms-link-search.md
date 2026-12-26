---
name: submitted-forms-link-search
description: Submitted Forms opened by a link that carries a search (?query=) or reads the dates by submission (?date_type=submitted): the chips that show it and take it off, the empty list's words
module: list_link_search
---

## What does a link's search show on Submitted Forms?
- The list keeps `query` in the session as its other filters, and `pg_submitted_form_list_filter()` narrows the rows by it; no field of the screen sets it. While it is set a pressed chip "Search: <words>" stands under the toolbar (`pg_list_link_search_chip()`, `includes/fn/list_link_search.php`); its press sends `query=` with the page's `list_tab`, so the other filters and the Summary tab stay.
- Symptom before (#20441): nothing on the screen said the list was searched. The link about an account's unsure submissions (`pg_privacy_unsure_forms_url()`) left it short for the rest of the session and records looked gone.
- The toolbar's own search box is another search: the list table driver's, never in the session.

## Which other filter does only a link set?
- `date_type=submitted` (the dashboard's line for older submissions, `dashboard-older-waiting.md`): the period reads the submission date, not the last change. Chip "By submission date"; its press goes back to the last change. The default, last change, shows no chip.
- `sender=visitors` (the dashboard's greeting and its "N new forms" chip): chip "Sent by visitors" (`greeting-forms-from-visitors.md`).

## Where do the chips stand?
- On a line of their own under the toolbar, on both tabs. On a phone the toolbar's filters are one row that scrolls sideways, where a chip was out of sight.

## How are the words written?
- Inside direction isolates (U+2068, U+2069), cut at 32 columns in PHP: the browser's ellipsis cuts a right-to-left name at its beginning. The title holds them whole.

## What does the empty list say?
- "No records found. The search “…” narrows this list." with "Clear the search" (`pg_list_link_search_empty()`), before the words for no form and for older submissions.

## Do other lists hide a filter a link set?
- Read in the code (2026-12-25): Contacts, Shipping Report and Orders keep request values too, but narrow only by filters their screens show.

Test: `tests/list_link_search_test.php`.

Related: docs/memory/ui/submitted-forms-answered-filter.md, docs/memory/ui/contact-list-two-tabs.md
