---
name: language-switcher-widget
description: Language Switcher system widget on a translated page: the served language's row is current under Smart active state; language names carry translate="no" (#14737)
module: widgets_language
---

## What is it?
- The token-based system widget of 2026.4.6 (`language_switcher` in `SW_TYPES`), drawn by `_render_system_widget_language_switcher()` (`includes/fn/widgets_language.php`) when the page is drawn, before the language pass. The Language Switcher Button component is a separate thing: `language-switcher-component.md`.
- Rows from `pg_sw_language_rows()`: source language first, each linking this page in that language. Tokens: `__language_label`, `__language_url`, `__language_active_class`, `__language_aria_current` in a row; `__current_language_label` on the button.

## What does `_pg_sw_language_stamp_links()` add?
- On a link bound to `__language_url`: `hreflang` and `lang` (the language code), so `pg_tr_rewrite_links()` leaves its address alone.
- On that link and on every element bound to `__language_label` or `__current_language_label`: `translate="no"`. An attribute the operator wrote on the node is kept.

## Which row is current inside "Smart active state"?
- `pg_apply_smart_active()` (`includes/fn/designer.php`) compares a link carrying `hreflang` by its language, never by its address: it is current exactly when its `hreflang` is the language served (`pg_tr_active() ? pg_tr_language() : pg_tr_source_language()`, or `$ctx['language']`).
- Such a row lights its link and its `nav-item` / `list-group-item` item only, never the dropdown button around it.
- A row drawn as a button (`btn`, EN | TR side by side) is compared the same way; before the bug hunt of 2026-12-10 the `btn` skip came first, so such rows lost the marking their tokens set and none was marked.
- Why: the request is compared without its language directory, so on `/tr/`, `/tr/index`, `/tr/?x=1` the source row (`/`, `/index`) matched and was marked current, the Turkish row not (#14737).
- Outside a smart-active fragment the row keeps what its tokens set.

## Why are language names never translated?
- A language is named in that language. "English" is a text with a translation, and the finished-page pass (`pg_tr_render_db_words()`) swapped it: "İngilizce" on `/tr/`, "Inglés" on `/es/` (#14737).
- Since PR #14743 its text-node pass holds every element marked `translate="no"` or class `notranslate` out of reach (`pg_tr_hold_marked()` / `pg_tr_release_marked()`, `includes/translate/content.php`), and its leaf-block pass leaves a block whose words all stand in marked elements alone. A marked word inside a sentence stays part of the sentence's stored text, so no stored hash changed.

## Where is it tested?
- `tests/language_switcher_widget_test.php`: smart active on a source page, a target page, a target page with a query string and the target's home page (a child PHP process with `LANGUAGE_PATH`); the word pass over a marked row inside an `<li>` and alone; the stamp.
