---
name: legacy-moved-look
description: A classic page keeps its look after the bulk move: menu, login and cart widgets draw the classic region's markup, photos stay bare, videos keep {path}; what a site moved earlier does
module: legacy_region_starters, widgets_menu
---

## What is the rule?
- A page looks to the visitor after the move as before, wide and on a phone, and its content stays editable. The editor's starters are Bootstrap 5; a moved design loads the classic theme's sheet and scripts, which know only the classic regions' names.

## Which layout does a region's widget get?
- `pg_lrs_tree()` (`includes/fn/legacy_region_starters.php`, loaded by the run): the region's own markup as nodes, for a design `pg_lrs_keeps_classic_theme()` finds. A design on Bootstrap and a widget added by hand keep the editor's starters.
- Menu: `ul.software_menu`, five levels, each item's `<li>` and link with `__menu_item_class` (`pg_menu_item_class()`, the classic menu's rule), then the clearing div the region's tag printed.
- Login: header and footer of the region read together (one link may open in the one and close in the other), `__user_username`, badge with `__user_badge_class` (`pg_user_badge_class()`), the sign-in form when the region has it.
- Ad region and comments keep the editor's starter: the dry run lists them as "New look" (`pg_ltd_widget_new_look()`).

## What does the Menu widget do for the classic list?
- `pg_mw_has_classic_list()`: an element with the id `software_menu_<name of the drawn menu>`. It keeps that id (Theme Designer themes style it), an item without an address gets `javascript:void(0)`, and `pg_menu_effect_script()` prints the Pop-up or Accordion line; none in an e-mail or a Preview widget. `software_menu_item_<id>` ids are not written.
- The menu placed twice gives the id twice, as the classic region: both lists take the theme's rules; `init_menu()` marks the first one only.
- On the canvas a classic theme hides `ul.software_menu` until its script ran; the canvas sheet shows it. A list drawn again there lacks what the script added, so it stands unstyled in the editor only.

## Why were photos and the video lost?
- A theme's script reads `.background-image-holder`'s direct child `<img>`; the Image element stood in a `<picture>` (`url(undefined)`). Images read from a classic page carry `_bare`: `srcset` only, `sizes` 30 px over the window (a classic row stands 15 px out on each side; a masonry tile came out narrower).
- libxml percent-encodes `href`, `src` and `action`, so `{path}` in kept markup was never filled, and closes `<source>`, `<track>`, `<wbr>` it takes for containers: `pg_di_dom_html()`, `pg_di_settle_voids()`. A `<picture>` with a `media` file stays whole. A no-break space is text.

- On the canvas alone the Studio's wrapper still stands between, so the theme's script finds no picture: the header photo is missing in the editor and the console shows one 404 for `/undefined`. The site is right.

## What does an owner who moved earlier do?
- A save, Rebuild Page HTML or a second move mends nothing: the parts made then are taken again (tried: 254 rows before and after). Back to classic, delete the set's shared components and system widgets (`shared-components-panel.md`), move again. Edits made in them are lost.

## Tests?
- `tests/legacy_region_starters_test.php`, `tests/designer_region_import_test.php`, `tests/image_responsive_test.php`. Sandbox: the home-1 set's 148 pages, same height before and after, no new failed request.

Related: docs/memory/designer/legacy-overview.md, docs/memory/designer/legacy-page-parts.md
