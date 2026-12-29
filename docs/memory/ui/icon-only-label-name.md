---
name: icon-only-label-name
description: A label with a title and only an icon gets a prohibited aria-label from the panel's title popover; it says its words in a .visually-hidden span
---

## Why does an icon-only `<label>` with a `title` get `aria-label`?
- `pgBindTitlePopovers()` binds every `[title]` as a popover, and Bootstrap 6's `Tooltip._fixTitle()` writes the title into `aria-label` on any element with no text. `aria-label` is prohibited on a `label` (axe `aria-prohibited-attr`, serious). The PHP writes only `title`, so the source alone does not show it.

## What is the markup?
- `<label class="input-group-text" for="…" title="…"><i class="bi bi-…" aria-hidden="true"></i><span class="visually-hidden">…</span></label>`: the label has text, so no `aria-label` is written, and the hover popover and the look stay. The field keeps its own `aria-label`.
- `pg_filter_select()` draws it for its `icon` option; a hand-drawn filter form writes the same.
- A label holding a Material Icons ligature (`visibility`, `groups`) has text already and gets no `aria-label`.

## What keeps it?
- `tests/panel_title_label_override_test.php` scans panel PHP and JS for a `<label title>` with nothing but empty `<i>` icons. Its known list only shrinks: the `#status` label of the variant sets list (`product_builder.php`) is on it.
- `tests/output_test.php` holds the markup of `pg_filter_select()`.

Related: docs/memory/ui/panel-field-title-override.md, docs/memory/ui/panel-accessible-names.md
