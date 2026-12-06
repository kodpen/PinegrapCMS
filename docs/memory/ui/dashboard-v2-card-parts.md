---
name: dashboard-v2-card-parts
description: New dashboard card parts: the registry, parts in a layout entry and a card request, the card function's fourth argument, every on a timed refresh, the "Parts" group of the settings
---

## What is a part?
- A named piece of one card with its own data, on or off for each person in the card's settings under "Parts". A card with no part shows no "Parts" group. A part off costs nothing: the card function does not read it and the answer has no key for it.
- The registry is `pg_dashboard_v2_card_parts()` (`includes/dashboard/v2/cards.php`): card id => key => `label`, `default` (0/1), `every` (seconds between two reads on a timed refresh, 0 for every one). The parts: `engagement` => `people` ("Users", 1, 60), `shop` => `stock` ("Stock", 1, 0), `files` => `optimize` ("Needs optimizing", 0, 0), `ga` => `pages` ("Top pages", 0, 0), `team` => `overloaded` ("Overloaded", 0, 0).

## Which default does a part get, and what must it never do?
- A part bringing back what the old dashboard showed starts on (Users, Stock); one widening a card starts off. The Firewall card's "Turn on the firewall" link is not a part.
- No schema change: parts live in the JSON of `dashboard_layout.layout`. A part is switched only in the settings, never on the card's face (`dashboard-v2-drawn-look.md`).
- A part off reads no rows and sends nothing. A part needing an index is a schema question for the architect.

## How does a layout hold them?
- An entry carries `parts` only for the keys the person switched: `{"id":"engagement","w":"S","per":0,"cmp":0,"badge":1,"parts":{"people":0}}`. A key not stored follows the default, so a default changed later reaches everyone who did not choose.
- `pg_dashboard_v2_parts_clean($id, $sent)` (pure) keeps only that card's keys with an int 0 or 1; `pg_dashboard_v2_layout_clean()` and `pg_dashboard_v2_grid_layout()` run it and leave out an empty map. A preset names no parts. A role's shared layout goes through the same clean, so it carries them.
- The page's config lists each card's parts: `config.cards[id].parts`, a list of key, label, default, every (`pg_dashboard_v2_parts_config()`).

## How does a card get them?
- `load()` in `pg_dash.js` sends `parts` beside `id`, `per`, `cmp`: each key 1 or 0 (`pgDash.partsNow(entry)`: the entry's value, else the default).
- `pg_dashboard_v2_cards_asked()` (`run.php`) turns it into key => bool with `pg_dashboard_v2_parts_on()`; `pg_dashboard_v2_card_run()` calls the card function with a fourth argument `$parts`. A three-argument card function runs as before. The gate is checked first: a part never widens who may read a card.
- A part's data is the answer's key of its name (`data.people`). While it is there, `pg_dash.js` clears `data.empty`, so the renderer draws the card.

## What does every do?
- On a timed refresh a part read less than `every` seconds ago is sent as 0 and the renderer gets the part's data of the last answer (kept in `partsRead`). The first load, a settings reload and "Try again" always read it.
- `pgDash.partFresh(at, every, now)` (pure): `at` is when the request was sent, one second of grace, so a refresh as long as `every` reads the part. Stamped on the answer, Users (60) on the default 60 s refresh was read every two minutes (#13151).

## How is the "Parts" group drawn?
- `partsGroup()` in `pg_dash_edit.js`, after Period and Compare and before the "New" badge check: `.pg-dash-settings-row` with `role="group"` named by its kicker "Card parts" (Turkish "Parçalar"; the key "Parts" reads "Yedek Parçalar", a shop word), one `.pg-dash-check` a part, input id `pg_dash_part_<card>_<key>`.
- A change writes the key into `entry.parts` and calls `pgDash.reload(entry)`. Save sends `parts` (only when not empty); Cancel places the entries copied on entry, parts included, and `pgDash.place()` asks again for a card whose parts differ.

Pinned in `tests/dashboard_v2_parts_test.php`. Related: docs/memory/ui/dashboard-v2-edit-mode.md, docs/memory/ui/dashboard-old-new-parts.md, docs/memory/ui/dashboard-v2-engagement-card.md
