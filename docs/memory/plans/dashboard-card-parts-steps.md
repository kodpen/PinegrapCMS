---
name: dashboard-card-parts-steps
description: Plan dashboard-card-parts, DP1 part one, the parts mechanism: the registry, parts in a layout entry and a card request, a card function's fourth argument, the "Parts" group of the settings
---

## Where is the plan?
- `dashboard-card-parts.md`; board P3 of the drawing. The Users part, where it breaks and the tests: `dashboard-card-parts-steps-2.md`.

## DP1: where are a card's parts listed?
- New `pg_dashboard_v2_card_parts()` in `includes/dashboard/v2/cards.php`: card id to part key to `label` (`lang()`), `default` (0 or 1) and `every` (seconds between two reads on a timed refresh, 0 for every one). After this step: `engagement` holds `people` ("Users", 1, 60).
- New pure `pg_dashboard_v2_parts_clean($id, $sent)`: only that card's keys, each 0 or 1; a key not sent is left out. New pure `pg_dashboard_v2_parts_on($id, $stored)`: every key of the card as true or false, the stored value or the default.

## DP1: how does a layout hold them?
- An entry gains `parts`, a map of the keys the person switched: `{"id":"engagement","w":"S","per":0,"cmp":0,"badge":1,"parts":{"people":0}}`. An entry with nothing switched has no `parts`.
- `pg_dashboard_v2_layout_clean()` (`layout.php` 212) keeps `parts` through `pg_dashboard_v2_parts_clean()` and drops an empty map. A stored card the person may not see goes back whole, as today.
- `pg_dashboard_v2_grid_layout()` (`page_grid.php` 30) gives the page the entry's stored `parts` (cleaned); the page's config gains each card's parts (`config.cards[id].parts`: key, label, default, every).
- A preset (`presets.php`) names no parts: its cards start at their defaults. A role's shared layout goes through the same clean, so it carries them.

## DP1: how does a card get them?
- `load()` in `pg_dash.js` (622) sends `parts` beside `id`, `per`, `cmp`: each key's state now (the entry's value, else the default).
- `pg_dashboard_v2_cards_asked()` (`run.php` 43) reads it through `pg_dashboard_v2_parts_on()`; `pg_dashboard_v2_card_run()` calls the card function with a fourth argument `$parts` (key to bool). A card function with three arguments runs as before.
- A part's data is the answer's key of the part's name (`data.people`), absent while the part is off. The card's gate is checked before anything, as today: a part never widens who may read a card.
- `every`: on a timed refresh (`refresh()`, `pg_dash.js` 659) a part read less than `every` seconds ago is sent as off, and the renderer is handed the part's data of the last answer. The first load, a reload after a settings change and "Try again" always read it.

## DP1: how is the "Parts" group put together? (board P3)
- `openSettings()` in `pg_dash_edit.js` (592): after the Period and Compare segments and before the "New" badge check, for a card that has parts: a `.pg-dash-settings-row` with the kicker "Parts" (`.pg-dash-settings-label`) and under it one check a part (`.pg-dash-check`, input id `pg_dash_part_<card>_<key>`, the part's label). The row is a `role="group"` named by its kicker.
- A change writes the key into the entry's `parts` and calls `pgDash.reload(item.entry)`: the card is drawn again at once. Save stores it with the layout (line 92 gains `parts`); Cancel puts back the entries copied on entry, parts included.
- A card with no parts gets no group: its settings stay as they are.
- Nothing else of the panel moves: Done stays last, the first control still takes the focus.

## DP1: which tests for the mechanism, red first?
- `tests/dashboard_v2_parts_test.php`: `parts_clean` drops an unknown key, a key of another card and a value that is not 0 or 1; `parts_on` fills the defaults; the layout clean keeps a switched part and drops an empty map; a request without `parts` runs the card at its defaults; every key of `pg_dashboard_v2_card_parts()` names a card of `pg_dashboard_v2_cards()` and has a label.

Related: docs/memory/plans/dashboard-card-parts.md, docs/memory/plans/dashboard-card-parts-steps-2.md, docs/memory/ui/dashboard-v2-edit-mode.md
