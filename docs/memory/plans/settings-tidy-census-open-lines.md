---
name: settings-tidy-census-open-lines
description: Settings census, second round, the line the first left open: two switches for deleting many at once; readers, ways to join
---

## How was this read?
- On development 9b7d8c09c, the code and the cards on a sandbox (2026-12-25). Paths under `pinegrap/`. Which value wins is the architect's to decide; the plan that takes a line deletes it.

## Deleting many at once: which two switches?
- Accounts and sign-in › Deleting many at once, "Delete everything a filter matches": `config.mass_deletion`, read as `MASS_DELETION` by `view_contacts.php` (Delete All Contacts), `view_submitted_forms.php` (Delete All Forms), `view_log.php`, and `pg_log_clear_allowed()` for the Performance, Firewall and 404 logs. Its help is wrong in two places: #20895.
- Assistants and agents › Bulk changes, "The assistants may propose deleting records in bulk": `config.ws_ai_bulk_delete`, read by `ws_bulk_delete_allowed()` for `ws_bulk_input()`, `ws_bulk_start()` and `ws_bulk_guide()`. Only an administrator changes it. The person who asked applies the card with their own rights, at most 1000 records.
- They are two columns and never read each other. First off, second on: no Delete All Contacts button, yet an assistant's card may delete every contact a rule reaches. First on, second off: the button works and the assistant refuses. Submitted forms and logs are out of the assistants' bulk reach.

## Ways to join the two switches
- A (recommended): one row, Deleting many at once, holds both switches, each with its own column and value; the second stays an administrator's. The card in Assistants and agents, which holds nothing else, goes; its anchor and the three texts naming it (`bulk.php`) lead to the row. Running sites: no value changes.
- B: one switch for both: a site with the two set differently loses one of its answers.
- C: both stay, each names the other with a link.
- `ws_bulk_settings_post()` and the card's form outside the dialog have no caller left: the step removes them.

Related: docs/memory/plans/settings-tidy-census.md, docs/memory/ui/settings-accounts.md
