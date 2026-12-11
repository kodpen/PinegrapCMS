---
name: page-ease-round
description: Create Page and Edit Page ease round (ER2, #15031): what stopped a first-time user, how the type choice reads now, the card names, what was left for a second round
---

## What stopped the job?
- Tried on a sandbox as a first-time user: add a plain page, then a Catalog page, at 1440 and 390 px, light and dark.
- The Page Type select said only the type's name; nothing told what a Login, Folder View or Express Order page is. Its group "Miscellaneous" mixes sign-in pages with Error, Photo Gallery and Search Results.
- On a phone the status column stacked last: the type was chosen under the whole SEO card, after the type's settings it shows.
- Card names said nothing: "Main Informations" held the name and address, "Content Options" the folder and styles, "System Options" the chosen type's settings.
- Other types' settings were already hidden (`d-none` rows, `page-edit-layout.md`), so "only the chosen type's options" needed no change.

## How does the type choice read now?
- Under the select, one line of the chosen type (`pg_page_form_type_lines()` in `includes/forms/page_form.php`, one per `get_page_type_names()` type), `#page_type_hint`, `aria-describedby` from the select.
- All lines ride on the select as `data-pg-type-lines` (JSON); `bindPageTypePicker()` (`backend.src.js`) swaps the hint on change.
- Create Page: the status column is `order-0 lg:order-2`, so below lg the type card comes first. Edit Page keeps `order-2` (its status box holds the Summary).

## What are the cards called?
- Name and Address, Folder and Style, Page Type Settings (`#options_row`, also the designer's Page Type pane). New keys; the shared "Main Informations" and "Content Options" keys are untouched for other screens.
- The catalog's "leave unselected for all product groups" hint no longer sits right-aligned.

## What pins it?
- `tests/page_screen_field_names_test.php`: the literal posted names of the three files, unchanged. `tests/page_type_lines_test.php`: a line a type, on the picker, swapped by the script; the card names.

## What was left for a second round?
- The grouping of `select_page_type()` (shared with the Pages list quick edit): "Miscellaneous" could split into sign-in pages and site pages.
- A starting-point sheet of choice cards (`screen-composition-rules.md`) instead of a select, for a new page.
- Layout Type (System/Custom) stands first in Page Type Settings; few people change it, so it could fold under "Advanced".
- The long SEO help texts (canonical address, noarchive, snippet length) are over one line each.
- Express Order and Shopping Cart settings are long single lists with no groups.
