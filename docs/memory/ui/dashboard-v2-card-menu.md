---
name: dashboard-v2-card-menu
description: A new dashboard card has one "…" menu, in its head: pgDash.cardMenu() turns the frame's card-settings button into a menu with the renderer's items (Set up your site, Start here; #12590)
---

## How many "…" menus does a card have?
- One, in the card's head. The frame draws `.pg-dash-card-edit` (opens the card's settings, `pgDash.edit.enter(id)`; none while the dashboard is locked). A renderer that needs its own items calls `pgDash.cardMenu(id, label, items)` (`assets/js/pg_dash.js`): the head's button becomes a menu with "Card settings" first, then the items.
- Before, Set up your site (`launch`) and Start here (`starthere`) drew a second "…" in their body beside the head's one: two menus on one card (#12590).

## How is the menu built?
- `pgDash.menu(label, items, buttonClass)` returns `span.pg-menu-wrap` with the icon button (`data-bs-toggle="menu"`, aria-label) and `ul.menu.pg-menu-end` of `button.menu-item`; each item is `{text, run}`. The step rows' "Not for this site" menu of `pg_dash_cards_launch.js` uses it too.
- The menu button keeps the class `pg-dash-card-edit` (its wrap is `.pg-dash-card-menu`), so it takes the head button's place and look and hides in edit mode like it.
- Every `draw()` of a card puts the plain head button back first (`cardMenuClear()`); the renderer adds its menu again, so a reload never stacks menus. Locked: the menu is appended to the head without "Card settings".

## Which items do the cards add?
- Set up your site: "Change purpose", "Agency summary", "Hide set-up" (`launch-journey-setup-card.md`).
- Start here: "Hide" (stores `tour_seen`).

Related: `dashboard-v2-edit-mode.md` (the card's "…" opens its settings).
