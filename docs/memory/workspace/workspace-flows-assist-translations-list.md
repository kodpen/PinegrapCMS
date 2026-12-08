---
name: workspace-flows-assist-translations-list
description: Translations area of the assistant box, the list and the screens: filter "Translation missing" and its languages, the card's row, the drawer's language tabs
---

## Which filter?
- `translation_missing` {kind, days 0, languages}: a source with `translation` (`page`, or `record` for form sources) on a site with target languages; SQL `ws_assist_tr_missing_sql()`.
- Its codes (`ws_assist_tr_filter_codes()`): the languages the box's narrowing keeps, of those the chosen ones; a record lacking only a language the job may not write is not picked (#14325). Run and trial pass `scope` in the filter context. Chip "Translation missing · EN, DE"; on the Job tab the filter's language chips sit under the filters.

## What do the card and the drawer show?
- Card rows stand under the page or record (`ws_assist_item_type()`). Row title "<title> · EN, DE"; applied, line "Translation written".
- Drawer: a tab a language "Translation EN · 14 new" (or "N changed"), columns "Source · <language>" and "The assistant's translation · <language>", first `WS_ASSIST_TR_FOLD` (3) texts, then "… N more texts" / "… N more". No Edit on these tabs.

Related: docs/memory/workspace/workspace-flows-assist-translations.md
