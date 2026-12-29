---
name: panel-field-title-override
description: A labelled panel field carries no title: Bootstrap 6 copies a popover title into aria-label, replacing the label as its name; what replaces the title, the scan test, what is left
---

## Why may a labelled field not have a `title`?
- At ready, `pgBindTitlePopovers()` (`backend.src.js`) binds every `[title]` without `.no-popover` as a hover popover. Bootstrap 6's `Tooltip._fixTitle()` then copies the title into `aria-label` on an element with no `aria-label` and no text (every `input`, an empty `select`), and removes the title.
- On a field with a `<label for>` (or `aria-labelledby`) that `aria-label` replaces the label as its name ("Select/Deselect All" for a "Select All" switch), and the hint shows only on mouse hover, never on focus or touch.

## What replaces the title?
- A title that repeats the label: drop it (the "Select All" switches of the page, calendar event, organize contacts and user permission lists).
- A real hint: print it under the field as `<div class="form-text" id="<id>_hint">` through `lang()` and add `aria-describedby="<id>_hint"` (`#ws_hol_to`; else bound at runtime, `field-help-describedby.md`). Never keep a title beside `aria-describedby`: the popover sets and removes `aria-describedby` itself when it shows and hides.
- A hint on a switch or check in a row of controls: one `form-text` under the rows with an id, each control `aria-describedby` it (`#tr_auto_hint`, `#tr_remove_hint` of the Site Languages card).
- An icon-only button whose name changes with its state: `no-popover`, a `title` and its own `aria-label`, both rewritten by the script; a popover would keep the first text, since `_fixTitle()` stores it once (the review toggle of `translations.php`).
- A hint on a toolbar control, where a line under it breaks the row: a compact tooltip (`no-popover` + `data-bs-toggle="tooltip"`), which keyboard focus shows too (a select's option text keeps Bootstrap from writing `aria-label`; an input would still lose its label this way).
- A label that is only an icon (a Material Icons ligature such as `visibility`, or `<i class="bi …">`): give the field its own `aria-label="' . h(lang('…')) . '"` with the title's text; the title may stay for the hover (`#filter_select` in `view_products.php`, `#status` of the variant sets list in `product_builder.php`); the label itself: `icon-only-label-name.md`.

## How is it kept?
- `tests/panel_title_label_override_test.php` scans panel PHP and JS (not `lib/`, `vendor/`, `.min.js`) for an input, select or textarea with a title, no `.no-popover`, no `aria-label`, and a `<label for>` on its id (a PHP or JS id expression too) or `aria-labelledby`. Its known list holds the fields not fixed yet, only shrinks and is empty now.

## What is left?
- Nothing labelled: the known list is empty since the "Select All" switches of `view_contacts.php` and `view_submitted_forms.php` lost their title; the others got their own `aria-label` in #2668.
- Hover-only help on a label or icon (`title` + `data-bs-content`, a " (?)"): Folder, Design File/Theme, menu item Enable Security, Page Name and Catalog Name addresses, Migration URL, Paraşüt ID, the Custom layout reason and the barcode Last Scan help are now `form-text` + `aria-describedby` (an address pattern in `<code>` via `h()`). Pinned by `tests/field_hint_visible_test.php`.
- Unlabelled fields: the image picker's Folder and Access selects had no name. Since #8502 they and the product group `#select_all` carry `aria-label` + a compact tooltip (test `..._unlabelled_hints_are_tooltips`); since #8568 so does the explorer's `#select_all`, and the designer's e-mail page select and image Loading attribute select carry their row's name as `aria-label`, the Loading hint a `form-text` + `aria-describedby` (`..._designer_selects_named`).
- A `form-text` in the designer: its property panels are drawn after ready, so no popover or tooltip binds there.

Related: docs/memory/ui/panel-accessible-names.md, docs/memory/ui/panel-hint-tooltip-or-popover.md
