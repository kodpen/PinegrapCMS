---
name: dashboard-v2-card-menu
description: New dashboard card's three dots open one menu (Card settings on the card, own items, Edit dashboard, Remove with Undo); locked shows own items only (DG2, DG3)
---

## What do a card's three dots open?
- Always one menu (board 5 of `ui/dashboard-gallery-drawing/gallery.html`; removed once built, in git at `592ad1f18a`): Card settings; the card's own items between two lines; Edit dashboard; Remove from dashboard in the danger tone. Without own items a single line stands before Remove.
- Owner (2026-12-01): the dots opened options on one card and edit mode on the others, which left the person lost. Before DG2 the plain dots entered edit mode on the card's settings.
- Card settings opens the card's settings on the card (DG3, `ui/dashboard-v2-card-settings.md`); it no longer enters edit mode.

## How is the menu built?
- `pgDash.cardMenuItems(fixed, own, editing)` (`assets/js/pg_dash.js`, pure) gives the rows; `frame()` draws the menu with no own items, `pgDash.cardMenu(id, label, items)` redraws it with a renderer's items. Every `draw()` puts the plain menu back first (`cardMenuClear()`), so a reload never stacks menus.
- `pgDash.menu(label, items, buttonClass)`: items are `{text, run}`, `{line: true}` or `danger: true`; a function instead of a list is read again each time the button opens. Rows are `div.menu`'s own children (`button.menu-item`, `hr.menu-divider`): Bootstrap 6 walks only `.menu > .menu-item` with the arrow keys, so rows wrapped in `li` never took the focus and a phone threw "Illegal invocation". The step rows' "Not for this site" menu of `pg_dash_cards_launch.js` uses it too.
- The button keeps the class `pg-dash-card-edit` (wrap `.pg-dash-card-menu`) and hides in edit mode; the rows leave Edit dashboard out while editing. Its label is "More for {var:1}" (string `card_menu`). The menu's look reads the `--pgd-*` palette: 226 px, 34 px rows.

## What does Edit dashboard do?
- `pgDash.edit.editAt(id)`: edit mode without the settings; the card's grip takes the focus and the card is scrolled to the top of the view, under the sticky bar (`scroll-margin-top`).

## What does Remove from dashboard do?
- `pgDash.edit.drop(id)` (`pg_dash_edit.js`): asks nothing, places the layout without the card (the frame is parked) and saves it through `dashboard_layout_save`; a failed save puts the card back. Focus goes to the next card's title.
- `.pg-dash-undo` chip, fixed at the foot of the screen, after the grid in the page so Tab reaches it: "{var:1} removed" and Undo, announced through `pgAnnounce`. It stays 8 s, kept while hovered or focused and 8 s again after. Undo places the kept layout and saves it; entering edit mode closes the chip.

## And on a locked dashboard?
- No fixed items: a card shows the three dots only when its renderer adds items (`cardMenu()` appends the menu to the head).

## Which items do the cards add?
- Set up your site: "Change purpose", "Agency summary", "Hide set-up" (`launch-journey-setup-card.md`). Start here: "Hide" (stores `tour_seen`).

## What checks it?
- `tests/dashboard_v2_card_menu_test.php` (the rows in Node, the texts, Remove and Undo).

Related: `dashboard-v2-edit-mode.md`, `dashboard-v2-edit-bar-stays.md`, `dashboard-v2-card-settings.md`.
