---
name: settings-tidy-census-open-lines
description: Settings census, second round, the lines the first left open: the location database on two screens, two switches for deleting many at once; readers, ways to join
---

## How was this read?
- On development 9b7d8c09c, the code and the cards on a sandbox (2026-12-25). Paths under `pinegrap/`. Which value wins is the architect's to decide; the plan that takes a line deletes it.

## Location database: where is it, and who reads it?
- `pg_geo_settings_note()` draws the same lines and the button "Download the location database now" in Firewall and HTTPS › Countries and in Languages and Translation › Automatic Language Redirect. The button saves its whole pane.
- One database, files in `data/geo`, no column: the two cannot differ. Tried: downloaded from Languages, both cards said 2026-12.
- Read through `pg_geo_country()` by the country restriction (`waf.php`), the language redirect, markets (`markets_site.php`), a design's country condition (`page_audience.php`) and visitor statistics (`seo.php`). A shop using only markets finds the button on neither of its own screens.

## Ways to join the location database
- A (recommended): one row "Location database" in Visitors and privacy (its state, the button, the DB-IP credit); the two cards keep "Location of this request" and one line of state that leads there. Running sites: nothing stored changes, the job goes on.
- B: the row stays in Countries and Languages links to it: smaller, but a shop with the firewall off looks there for it.
- C: as today; the text is one function, so it cannot drift.

## Deleting many at once: which two switches?
- Accounts and sign-in › Deleting many at once, "Delete everything a filter matches": `config.mass_deletion`, read as `MASS_DELETION` by `view_contacts.php` (Delete All Contacts), `view_submitted_forms.php` (Delete All Forms), `view_log.php`, and `pg_log_clear_allowed()` for the Performance, Firewall and 404 logs. Its help is wrong in two places: #20895.
- Assistants and agents › Bulk changes, "The assistants may propose deleting records in bulk": `config.ws_ai_bulk_delete`, read by `ws_bulk_delete_allowed()` for `ws_bulk_input()`, `ws_bulk_start()` and `ws_bulk_guide()`. Only an administrator changes it. The person who asked applies the card with their own rights, at most 1000 records.
- They are two columns and never read each other. First off, second on: no Delete All Contacts button, yet an assistant's card may delete every contact a rule reaches. First on, second off: the button works and the assistant refuses. Submitted forms and logs are out of the assistants' bulk reach.

## Ways to join the two switches
- A (recommended): one row, Deleting many at once, holds both switches, each with its own column and value; the second stays an administrator's. The card in Assistants and agents, which holds nothing else, goes; its anchor and the three texts naming it (`bulk.php`) lead to the row. Running sites: no value changes.
- B: one switch for both: a site with the two set differently loses one of its answers.
- C: both stay, each names the other with a link.
- `ws_bulk_settings_post()` and the card's form outside the dialog have no caller left: the step removes them.

Related: docs/memory/plans/settings-tidy-census.md, docs/memory/plans/settings-tidy-census-seller.md, docs/memory/ui/settings-accounts.md, docs/memory/waf/waf-geo-country-lookup.md
