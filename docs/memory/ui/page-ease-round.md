---
name: page-ease-round
description: Create Page and Edit Page ease rounds (ER2, ES10, #15031): what stopped a first-time user, the type groups, card and group names, Layout Type under Advanced, one-line SEO help, what is left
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

## What did the second round (ES10) change?
- Use first: make a Login page, then an Express Order page. Sign-in pages hid in "Miscellaneous" among Error and Search Results; Express Order was 21 rows in one 1,724 px list (2,434 px at 390); Layout Type stood first for every type; SEO help ran up to 147 px a field at 390.
- `select_page_type()` (`includes/fn/forms.php`, also the Pages list quick edit): "Site Pages" (E-mail a Friend, Error, Folder View, Photo Gallery, Search Results) and "Sign-In Pages" (Login, Logout, Forgot/Set/Change Password). Values and rights unchanged.
- Express Order's groups: Cart and Products (offer code moved up here), Checkout Fields, Payment and Account, Buttons, Hook Code, After the Order. Shopping Cart's: Cart and Products, Buttons, Hook Code, After the Cart.
- A group is a heading row `pg_page_form_type_group()` with `data-pg-type-group`; `change_page_type()` shows only the chosen type's.
- Layout Type stands last in the card, in `pg_sub_fold()` "Advanced" with its value as the state; a Custom layout opens it.
- SEO: nofollow, canonical, noarchive and snippet help is one line; the old text stays under "How does this work?" (`pg_page_form_seo_help()`).
- Pinned by `tests/page_type_groups_test.php` and `tests/page_screen_field_names_test.php`.

## What is still left?
- A starting-point sheet of choice cards (`screen-composition-rules.md`) instead of a select, for a new page.
- Order Preview and other checkout types' long lists have no groups yet.
- Not verified (#15188): not tried on dev.pinegrap.com; keyboard-only use of the folds (native `details`) not tried separately.
