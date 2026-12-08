---
name: bug-hunt-areas-widgets-fill
description: Bug hunt of the typed fill and attribute bindings of system widget tokens (widgets_fill.php, widgets_attrs.php), 2026-12-08, #14580: three faults fixed, what read clean, what was left
module: widgets_fill, widgets_attrs
---

## What was looked at?
- `includes/fn/widgets_fill.php` whole: the suffix parse, each filter, an unknown word, chains, upper/lower/capitalize in `en`, `tr`, `tr_TR`, `az` with i, İ, ı, I, numbers and amounts, truncation, yes/no, line breaks, the decode/escape round, typed dates, the three fills (`pg_sw_fill_typed()`, `_longest()`, `_token_map()`).
- `includes/fn/widgets_attrs.php` whole: refused names, refused tokens, quotes and angle brackets in a value, a token inside a longer value, the mark/take queue in `_render_tree_node()`, bracket pairing in `pg_sw_attr_resolve()`, the empty switch drop. Tests: `tests/widget_fill_test.php`, `tests/widget_attr_bindings_test.php`.

## What was fixed in #14580?
- SVG animation attributes took a record value: `<set attributeName="href" to="{{title}}">` in a widget set a link's address to a visitor's text (`javascript:`). `attributename`, `to`, `values`, `from`, `by` are now in `pg_sw_attr_denied_names()` and its twin `SW_ATTR_DENY_NAMES`.
- `yesno` read only English words: a Turkish answer Hayır (or German Nein) showed Yes / Evet. `pg_sw_fill_no_words()` adds the No of each shipped language and of the page, folded as conditions fold.
- A suffix with an entity other than the five `htmlspecialchars` ones was not read: `truncate:2&nbsp;upper` (the rich-text editor's second space) became a date format and the filters were lost; `d&nbsp;m` printed the letters n, b, s, p as date parts. The typed fill decodes every entity and the parse splits on a no-break space too.

## What read clean?
- Turkish and Azeri case pairs, capitalize after a quote or figure, `number` and amounts with a unit, truncation before escaping, carets written as `&#94;`, markup values left unfiltered, the `<br />` round trip, unknown tokens keeping their suffix for the sweep, adjacent tokens, longest-first keys.
- Attribute names with spaces, quotes, `on*`, `xlink:href` in any case fail closed; values are escaped once; placeholders pair with their carriers in nested copies and list rows; the queue is taken by each element after its children.

## What was left, and why?
- Date month and day names (`F`, `l`, `M`, `D`) are English on a Turkish page: `prepare_form_data_for_output()` in `forms.php` uses `date()`, outside this area and documented in `designer/widget-fill-filters.md`.
- A switch bound to a value `0` or `no` (`checked="{{x}}"`) stays on; only an empty value drops it. The system flags write '' for off, so changing it is a behaviour question, not a fault.
- `truncate` counts code points: it can split an emoji with a skin tone or a flag; `lower` on an English page gives `i̇` for İ (Unicode's mapping). Cosmetic.
- `data-bs-sanitize` can take a record value; Bootstrap sanitizes tooltip and popover markup unless the designer writes it false, so it was not refused.
