---
name: site-keeper-languages
description: How a post of the Site keeper gets into the site's other languages (site_keeper_languages.php): its texts are read in when it is published, the next run writes them
---

## Why can the run that publishes not translate?
- `write_translation` names a text by its id, and a text has one only once the translations' store has read it. Before, only a person's "Update translations" read a form's records, so a post stayed in one language.

## What does publishing do?
- Architect (2026-12-28): it collects the texts of that one post, by the function "Update translations" runs; nothing else is collected again; where the blog's contents are not in translation, nothing happens.
- `ws_change_apply()` calls `ws_keeper_texts_collect()` once a change of the keeper's is written, by itself or by a person's press on its card (else that press would need a second one). Only an article the keeper made (`ws_keeper_article_own()`) that is on the site; its later change is read again too, else its old words would be translated.
- It reads through `pg_tr_scope_extract('record:<id>')` (`pg_tr_extract_form_record()`).
- Not in translation: the card says it, open and before Allow (note `untranslated`; every ready design ships that switch off), and the run's record does at the publication (`not_translated`). Both link to the page that draws the contents (`ws_keeper_translated_url()`, found by `pg_tr_record_form_page()`, which the Translations screen shares), for who may change the design.
- A system widget cannot be opened on its own (`edit_system_style.php?component=` answers 403). Allowed before the switch was turned on, the card keeps the note until the plan is asked again.
- "In translation" is "Include the contents in translation" of a widget that shows the form's records (`pg_tr_record_forms()`).
- No engine is called and no job is opened. A language that translates on save has its own job from the save, as before.

## Who writes the translation?
- The duty's next run: `ws_keeper_posts_brief()` names its live articles that lack a text in a language, with the languages (`ws_keeper_post_languages()`): those the gate lets it write, without one an engine's open job holds, and once a language, whatever became of the proposal.
- The permission for translations, the second check and the words from outside hold as for any change. After a run that read the web it waits for a person: the right "Publishes after reading the web" takes languages only of a record made in the same run.

## What does the permission need?
- A duty that translates and has no "Page information" gets it on "Reads" by the plan's check (`ws_keeper_duty_check()`, note `needs`), so the card shows it before Allow: without it each page's translation was refused and the run ended with nothing. The site's own limit stands above it.
- "Records" is not added: a reading cannot be narrowed to one collection (`scope` holds for an area that changes something), so it would open every form's records. The card says instead, open and before Allow, that posts cannot be translated (note `unread`, `ws_keeper_duty_settle()`); a writing duty reads its records already.

## Tried?
- Sandbox, the News design in French with English added, 24 articles (confirmed 1, 2026-12-28): one article read in 0.01 s, the other 23 untouched, its rows the same as a scan of the whole form leaves; a note to the editors held back; nothing read while no widget includes the contents.

Tests: `tests/site_keeper_languages_test.php`, `tests/site_keeper_shown_test.php`.

Related: docs/memory/workspace/site-keeper-posts.md, docs/memory/workspace/workspace-flows-assist-translations.md
