---
name: number-field-figure
description: A text bound to a Number field can be written with the page language's marks (Number format, the figure filter in _bindFormats.text); as stored is the default
module: widgets_fill
---

## How does a record's Number field print on a designed page?
- As it is stored (`125000`, `12500.50`), in every language: the field may hold a year or a lot number, and nothing says which.
- The designer may choose, on the bound text, Bind Data → "Number format" → "By the page language" instead of "As stored" (#20625): `125,000` in English, `12.500,50` in Turkish, `12 500,50` in French (no-break space).
- Marks: `pg_number_separators()`, the site's own setting for the language first. Swiss marks come only from that setting; `de-CH` is not in the known list.

## Where is the choice stored?
- `props._bindFormats.text = 'figure'`: a text filter without an argument (`widget-fill-filters.md`), so code view, copy, templates and translated pages carry it. No new prop, no column. A design without it reads "As stored".

## What does the figure filter do?
- `pg_sw_fill_figure()` groups the digits of `-?int[.frac]` as text, no float: no rounding, no decimal added. Anything else (`ask us`, a leading zero, `1e6`, several joined values) stays as it is; an empty value prints nothing.
- A condition compares the value before its format.

## What follows the one choice?
- The record view, the list, a mail drawn from the binding (in its reader's language) and the text of a list's feed: `pg_sw_feed_figure_tokens()` reads the formats of the list's own design.
- Never an attribute (`_apply_bindings()` drops `figure` for any prop but `text`), structured data, ActivityPub, Workspace records or the API: they stay in machine form.

## How does the canvas show it?
- `_sdBoundText(node)` in `style_designer.src.js` is the one place that gives a bound text's canvas value; a new drawing path calls it, or the edited card shows the stored form beside formatted ghost records.
- Its marks are the site's language, not the panel's: `software_money_format` through `pg_site_lang()`, and `pg_designer_preview_widgets()` draws inside `PgPageDrawing`.
- The sample of a Number field named year is the current year, else `12500.50`.

## Where is it not offered?
- On a page record bound outside a widget (no Format row there) and on row tokens of a nested list (`__…`), which are not recognised as Number fields.
