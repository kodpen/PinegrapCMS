---
name: bug-hunt-areas-language-switcher
description: Bug hunt of 2026-12-10 over the Language Switcher widget (after PR #14743): what was read, the one fault fixed (button rows under Smart active state), what was left and why
---

## What did the hunt read?
- `includes/fn/widgets_language.php` whole: `pg_sw_language_rows()` (the source address cut out of a target address, `/tr`, `/tr/`, `/tr/?x=1`, the home fallback for a non-page address, `pg_lang` dropped from the query), the stamp, the system widget's render (`show_codes`, `hide_current`, `has_languages`), the component's options, placeholder, markup and expand.
- The switcher's part of `includes/fn/designer.php`: `_pg_smart_active_target()` and the hreflang rows in `_pg_smart_active_fragment()`.
- `includes/translate/content.php`: `pg_tr_attrs_marked()`, `pg_tr_hold_marked()`, `pg_tr_release_marked()` and their use in `pg_tr_render_db_words()`.
- The editor's widget sample (`_SD_REGION_SAMPLES.language_switcher`, `_SD_REGION_LOOP_ROWS`) and the component's `_sdLangSwitcherMarkup()`.

## What was fixed?
- A switcher whose rows are drawn as buttons (`btn` links, EN | TR side by side) inside a navigation with "Smart active state": no row was marked. The `btn` skip in `_pg_smart_active_fragment()` came before the hreflang check, after the first step had already cleared the `active` class and `aria-current` the row's tokens set. Now a link carrying hreflang is compared by its language whatever its class (`tests/language_switcher_widget_test.php`, button rows).

## What read clean?
- Addresses on item pages (`/blog-detay/<item>`) and search (`/search?query=…`): the first segment is the page name, so the prefix goes in front and the query stays.
- A language switched off: the rows read the enabled languages per request; the router no longer answers its prefix. The component is drawn per request after the language pass, so nothing stale stays in a page body; system widgets are drawn per request too (the cached body holds the widget marker).
- Language names: the native name from the known list, or the row's label; kept out of the word pass by `translate="no"`.

## What was left, and why?
- The editor canvas draws the widget with fixed samples (English, Türkçe, Deutsch) whatever "Show codes instead of names" or "Hide the current language" say, and not the site's languages. The samples are the editor's documented sample set (`designer/canvas-sample-other.md`); following the settings is a change of that sample, not a fault on the site.
- `pg_tr_hold_marked()` treats a marked `<p>` or `<li>` left unclosed in hand-written HTML as holding the rest of the piece, so its words stay untranslated. The software writes closed tags; only own HTML can do this.
