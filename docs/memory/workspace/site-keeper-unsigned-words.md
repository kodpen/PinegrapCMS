---
name: site-keeper-unsigned-words
description: Texts of the site nobody can say who wrote last (translations, glossary terms, names of shared components and undrawn menus): how a Site keeper's run is given them
---

## Which texts are these?
- A translation, a glossary term, the name and the inside of a shared component, a library entry's name: no line says whose hand wrote them last, so `site-keeper-whose-words.md` cannot ask.

## What is the rule?
For a run that may still write by itself (`ws_keeper_words_asked()`); people's jobs and runs that wait already are given the answers as they are, so `ws_outside_words_inside()` does not change for it.
- `read_module` of `translation_strings` or `glossary`, or `read_record` of a translation: the run waits for a person from then on (`ws_keeper_words_unsigned_read()`). An empty list holds no words and marks nothing. Its card and log say "Translations" or "Glossary"; only a translation's page is kept as `outside_record`.
- `translation_progress` is about a page, so the page's last hand is asked: another hand's page comes by number, language codes and figures.
- `find_components`: components and library entries by number alone (`ws_keeper_words_unnamed()`); the blocks of the software keep their names.
- A page tool (`place_component`, `read_page` …) names a shared component or a library entry by its number or as `shared_ref`, in its errors too: no name, variant or open field (`ws_keeper_words_page_tool()`).
- `find_collections` and `bind_list`: a collection is the page its form stands on, so that page's last hand is asked; another hand's comes by number, without its fields.
- `read_site` of the menus: `menu_drawn` says which menu no page draws; the names in the note and the list of components are left out.
- `read_stuck_pages`: a label or an address that stands only inside a component is left out and counted (`left_out`).

## Does "Mend the pages" still work?
Yes. It changes the page's own tree alone, never a component (`ws_keeper_mend_refused()`), and needs no component's name for that.

## Does a duty that translates still write by itself?
Yes, while it opens the page with `read_record` and writes what is missing. Once it reads the list of strings or the glossary, its translations are proposals.

Tried on a sandbox with a stand-in for the assistant (confirmed 1, 2026-12-29).
Tests: `tests/site_keeper_whose_words_test.php`, `tests/page_mending_test.php`.
