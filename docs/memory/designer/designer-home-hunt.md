---
name: designer-home-hunt
description: Bug hunt of the Page Design Studio home (view_system_styles.php, PR #17092): what was fixed, what read clean, what was left
module: designer
---

## What did the hunt look at?
- The home drawn by `pg_designer_start_screen()` (`includes/designer_screen.php`), its script `assets/js/designer_home.js` and the panel actions its menu calls (`designer/design_publish`, `design_rename`, `design_delete`, `template_from_design` in `includes/panel/designer.php`).

## What did #17092 fix?
- A classic style listed as a design offered Rename, Turn into a template and Delete (and F2, Delete); the server refused each. The card now carries `data-classic="1"` and the menu leaves them out (`designer-home-menu.md`).
- A design's picture stayed up to five minutes old after its page was saved or put on the site: the address now carries the page's and the design's timestamps (`designer-home-pictures.md`).
- A row chosen from the menu left the keyboard on the page's top; the focus now returns to the card, chip or ⋯ button first.
- A name with `$&`, `$'` or `$$` was mangled in the delete confirmation and "No design matches"; a design renamed under a search stayed listed though the search no longer matched (`designer-home-script-rules.md`).

## What read clean?
- The server checks: the `designer` endpoint takes the token and keeps content roles to its allow-list, so `design_publish`, `design_rename`, `design_delete` and `template_from_design` are designer-only; rename cleans, refuses empty and taken names and an open design; delete refuses classic styles and an open design; set_draft keeps the home page and skips binned pages.
- `pg_designer_home_featured_id()` (one design, or the single holder of the home page), the status cell, the first visit's starts, the head row, page chips and `fitChips()`, menu placement at 390 px (kept inside the screen), Escape and Tab in the menu, the long press and the context menu not opening it twice.

## What was left?
- With two designs both holding a home page none is large; deleting one of them leaves the other a tile until a reload (the script reloads only after the large one or when one design is left).
- The ⋯ button's tooltip can stay shown over the open menu while the pointer rests on the button.
