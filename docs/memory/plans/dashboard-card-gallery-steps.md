---
name: dashboard-card-gallery-steps
description: Plan dashboard-card-gallery: what each step DG1-DG5 changes, where, and what it leaves to the next; the card steps DG6-DG9 are in dashboard-card-gallery-cards.md
---

## What does DG1 change (the bar and the side panel stay)?
- `pg_dash.src.css`: `.pg-dash-bar` sticky under the top bar in edit mode with its stuck ground and shadow; `.pg-dash-side` sticky with its own scroll while it stands beside the cards (`.pg-dash-work` wraps it under them below about 60.5rem); the phone band in two rows, the first sticky.
- `pg_dash_edit.js`: the status line under the title: the hint, "Unsaved changes" from the first change (the test the leave warning uses), "Saved" as today. Strings through `page_grid.php` and `tr_add.php`.
- A card moved with the keys or focused under the bar scrolls clear of it (`scroll-margin-top`).

## What does DG2 change (one menu)?
- `pg_dash.js`: the frame's button always opens `pgDash.menu()`; `pgDash.cardMenu()` only adds a renderer's items between the fixed ones. Card settings still enters edit mode on that card's settings until DG3.
- Edit dashboard: `pgDash.edit.enter()` without opening the settings, the card scrolled into view under the bar. In edit mode the menu leaves that item out.
- Remove from dashboard: the layout without the card goes through `dashboard_layout_save`; the Undo chip saves the layout it kept. Locked: the fixed items are not drawn.

## What does DG3 change (settings on the card)?
- The settings groups of `pg_dash_edit.js` become one function that draws them into a holder; edit mode's settings button and the menu's Card settings both use it. Outside edit mode the holder is the popover (the sheet on a phone) and each choice goes through the save `pgDash.periodChanged` uses, then the card is asked again.
- Width changes the card's span at once; the grid reflows without entering edit mode.

## What does DG4 change (the sketch set)?
- `pg_dash_panel.js`: `sketches{}` returns the drawing's SVG for each kind; the `.pg-dash-sk-*` span rules leave `pg_dash.src.css` and the tone classes come in.
- `gallery.php`: `pg_dashboard_v2_sketches()` lists the twenty kinds and `pg_dashboard_v2_gallery_cards()` gives each card board 3's kind. A kind the script does not know draws `rows`.
- A test holds the kinds list against the script's keys and every card's kind against the list.

## What does DG5 change (card styles)?
- One function for the new dashboard's styles (the four of `pg_dashboard_appearance_choices()` and the four new), read by `pg_dashboard_v2_look_clean()`, `pg_dashboard_v2_look_choices()` and `page_status.php`; the Auto backdrop map gains paper none, outline mesh, tinted none, sunset ember.
- `pg_dash.src.css`: the four styles under "Look: card style", light and dark, and their line in "the gauge by card style"; lights off and compact density hold on each.
- `pg_dash_panel.js`: Card style drawn as the grid of faces, a radio group moved with the arrow keys; the other Look rows stay segments.
- The old dashboard never reads the look, so a person on a new style who switches back sees the site's style there.

## What does every step's PR say?
- The board it followed and where it left it; what it could not open on the sandbox; the memory file it corrected.

Related: docs/memory/ui/dashboard-v2-edit-mode.md, docs/memory/ui/dashboard-v2-card-menu.md, docs/memory/ui/dashboard-v2-side-panel.md, docs/memory/ui/dashboard-v2-looks.md
