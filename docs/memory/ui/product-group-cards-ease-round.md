---
name: product-group-cards-ease-round
description: Second ease round (ES8) of Create and Edit Product Group: the name, catalog display and address cards named by content, Browse/Select explained, Details and web browser keywords folded
---

## What stopped the job "make a group whose customers pick a size on its page, with a picture and a search title"?
- Tried on a sandbox at 1440 and 390 px, light and dark, before the change (#15030).
- "Display Type" offered Browse and Select with no word of what each does: the meaning sat in a hover title and a hidden span. Select opened an old popover (inline-styled arrow) 740 px tall at 1440 (903 at 390) holding a second rich text editor, Details, mostly left empty.
- Card names said little: "New Product Group Information", "Catalog Page Display Options", "SEO". No field but Catalog Name had a help line, and that line spoke of "the product".
- Edit: Enable Attributes opened a second popover.

## How are the cards laid out now?
- "Name and description": name; short description ("Shown under the name in catalog lists."); full description with one line above the editor.
- "How the group shows in the catalog": Browse and Select each with its line visible under it (`.pg-group-display-choice`, the old keys, `aria-describedby` kept). Select shows, in the card itself (`#display_type_select_row`, plain `collapse`), Details folded (`pg_sub_fold()`, `#display_type_details_fold`), Search Keywords with a line, Edit's attributes. Open Select card: 441 px at 1440.
- "Address and search engines" (Edit keeps its SEO badge): Catalog Name says the address is made from the short description or the name when blank, with the pattern in `<code>`; title and description one line each; Web Browser Keywords folded (`#meta_keywords_fold`).
- A fold holding a value opens by itself: Details counts a picture or embed as filled (`strip_tags` keeps img, iframe, video, embed, object).
- Edit Product Group's Enable Attributes opens a plain `collapse` under its switch, no popover.
- `includes/forms/product_group_form.php` requires `includes/fn/sub_fold.php` itself: it is not loaded on every screen, and without it both screens died with "Call to undefined function pg_sub_fold()".

## What pins it?
- `tests/product_group_cards_names_test.php`: the eleven names the form column posts (read from the source; the cards need a database to draw), the card names, no popover, the folds' open rule.

## What is left?
- The drag order of Sorting is built (ES12, `chosen-list-drag-order.md`). The search goes through the picker's product kind (ES11, `picker-product-kind.md`).
- The image code dialog's tag list is still an alert line.
- For the architect: none of the cards' fields looked dead or doubled.
- Not verified (#15210): the attributes sorting list with real product attributes (the sandbox group had none); only its wrapper changed.

Related: docs/memory/ui/product-group-ease-round.md, docs/memory/ui/product-group-shared-form.md, docs/memory/ui/panel-ease-round-rules.md
