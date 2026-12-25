---
name: starter-header-menu
description: The starter design's own header menu by touch, mouse and keyboard (#18449): the classes toggle-sub and sub-closed, the menu button, Escape, Pop-up and Accordion menus in it, what a running site gets
---

Files: `data/backups/english_default/files/scripts.js` ("Mobile Menu"), the four `theme-*.css`, the two header regions in `sql.sql`.

## Which menus does the theme's script open?
- A menu with no effect. One set to Pop-up or Accordion is opened by `frontend.min.js` (#18388); the script leaves it alone. Before, it also put `toggle-sub` on those, whose `display: block !important` kept the sub-items shown after a touch outside.
- Both kinds behave the same: the first tap on an item with closed sub-items opens them, the second follows its link, Tab opens them, Enter follows the link, a touch outside closes them (#18283, #18303).

## What do the two classes mean?
- `toggle-sub` on the `<li>`: its sub-items are open. Set by a tap, by a click on a narrow window and by Tab's arrival; never by a mouse on a wide window, where `:hover` shows them and a class would keep them open after the mouse left.
- `sub-closed`: hidden although the pointer is on the item (Escape, a touch outside). It goes when the pointer leaves.
- `on` is the Pop-up effect's own class. The theme shows it too: on a wide window its lists were opened with opacity 0 for the keyboard.

## Where do narrow and wide differ?
- The theme changes at 990px. Above it a press outside closes at once; below it the menu stands in the page's flow, so it closes 300 ms after the press: closed at once, the page moved up under the finger and the tap hit something else.
- On a narrow window a touch outside the bar closes the whole menu, one inside the bar only the sub-items.
- An item with no page of its own closes at the second tap.

## What does the keyboard get?
- The menu button is a `<button>` with `aria-expanded`. Its name is "Menu" in the region; the script writes Menü or Menú for a page in Turkish, German or Spanish (`<html lang>`). A name the owner changed stays.
- Escape closes one step at a time and gives the focus back: the third level, the second, the menu. Tab out of a narrow menu closes it.
- `aria-expanded` stands on each link that opens sub-items, not on the headings of a mega menu, whose lists open with their top item.

## What else belongs to it?
- An item of the second level with sub-items has the theme's arrow and its sub-items are indented (`has-dropdown`).
- A third level without room on the right opens to the left (`make-left`, `position_dropdowns()`).
- A Pop-up menu's lists stand under each other on a narrow window. On a wide one their place is the menu's setting, so a third level at the right edge can still leave the window.

## Does a running site get it?
- No. It keeps its own `scripts.js`, theme files and regions, which the owner may have edited; there is no upgrade step.

Not seen: a real phone or WebKit. Test: `tests/starter_menu_test.php`.

Related: docs/memory/platform/starter-focus-and-link-names.md, docs/memory/ui/visitor-phone-hunt.md
