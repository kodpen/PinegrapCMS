---
name: data-site-access-grid
description: The Site access tab's access grid and the reach scale (a new part): markup, states, keys, what is posted, where its script and rules live
module: data_site_tab
---

## What replaced the four level selects?
- The access grid (`pg_data_site_access_grid()` in `includes/fn/data_site_tab.php`): a group label "Who may do what", one `div.pg-card-inner.pg-access`, the stops' names once in its head ("Nobody", "Named", "Members", "Everyone"; Turkish "Kimse", "Kişiler", "Üyeler", "Herkes"), then a row a permission (`.pg-access-row`): a grey icon tile, the name, the reach scale.
- A closed row is that one line. An open row has today's sentence under it (`p.pg-access-line`, `pg_data_site_price()`, words unchanged).
- "Named people" chosen with nobody named: in place of the sentence the amber warning "No one is named: this permission opens to nobody." (`.is-missing`, `pg_data_site_people_missing()`). The picker shows only at that stop and keeps who was chosen at another; the captcha switch only on Add at Everyone.

## What is the reach scale?
- A look part, `pg_reach_scale($name, $stops, $value, $labelledby, $describedby)`: `span.pg-reach[role=radiogroup][data-pg-reach]`, a `label.pg-reach-stop` a stop holding a radio, a dot and a knob; `--pg-reach-at` the chosen stop, `--pg-reach-stops` their count. On the Design examples screen as the pattern "Reach scale", mixed state and empty column included.
- The checked radio's knob shows (CSS sibling rule), its dot hides. Stop 0 is closed (`.is-closed`): no fill, a grey knob with `bi-lock-fill`. Open: the accent knob with the level's icon (`pg_data_site_level_icons()`), the rail filled up to it, passed dots in the accent (`.is-passed`).
- A null value is the mixed state (`.is-mixed`: no stop chosen, a striped rail; `pg_reach_style()`), a null stop an empty column (`.pg-reach-gap`); the permission picker of Application Access uses both.
- A stop's `title` is the level's full name ("Named people", "Every signed-in member"); the panel's tooltip layer shows it. Three stops (Update, Delete) take three quarters of the width from the left.
- Keys: Tab enters at the checked stop; Left and Right move one stop and stop at the ends; Home and End go to them. Focus: a 2 px accent ring 2 px off the knob.
- On a phone (575.98 px and less) the scale is 184 px and the row padding 12 px.

## What is posted?
- Nothing changed: the radios are `site_level[view|add|update|delete]` with values 0 to 3 as the selects had; `site_people[action][]` and `site_captcha` as before. `tests/data_site_tab_test.php` pins the names and values.

## Where are the script and the rules?
- `assets/js/pg_data_site_tab.js` (not bundled; `pg_data_site_tab_script()` prints its tag beside the tab and on Design examples) replaced the inline lines of `workspace_wtables.php`: the line, the picker, the captcha and the fixed value's box; `assets/js/pg_reach.js` (`pg_reach_script_tag()`, once a page) draws every scale and holds its keys. DSA2 and DSA3 added the summary, the set-ups, the column list and the foot to it.
- The rules are in `backend.src.css` under "Site access tab of a Data table"; each value is a look token.
- Built in #16217 (DSA1 of the tab's redraw; DSA2 #16245, DSA3 #16264); `pg_data_site_access_pane()` and `pg_data_site_captcha_field()` moved there from `data_site.php` unchanged.

Related: docs/memory/workspace/data-site-access-tab.md, docs/memory/workspace/data-site-access-drawing.md
