---
name: data-site-access-redraw-grid
description: Plan data-site-access-redraw, step DSA1 in words: the access grid of four rows and the reach scale, a radio group on one rail, with its states, keys and phone measures
---

## The access grid (boards 3, 4 and 5)
- One card, `div.pg-card-inner.pg-access`, in place of the four selects. Its head names the stops once: "Nobody", "People", "Members", "Everyone" (`--pg-text-meta`, `--pg-fg-3`).
- A row a permission (View, Add, Update, Delete), `.pg-access-row`: a gray icon tile, the name, the reach scale in a 232 px column; row padding 10 × 16. A closed row is that one line. An open row has today's sentence under it (`p.pg-access-line`, `pg_data_site_price()`, words unchanged).
- "People" chosen: today's picker opens under the row (`pg-combobox pg-input-sm`, the same search and the same right); at another stop it hides and keeps who was chosen. Nobody chosen yet: in place of the sentence an amber warning, "No one is named: this permission opens to nobody." (`.is-missing`).
- Add at "Everyone": today's captcha switch and its provider line under the row; hidden at another stop.
- Update and Delete have three stops, with no "Everyone", as today; at "Members" the sentence says a member changes only the rows they added.

## The reach scale (board 7)
- New part. `span.pg-reach[role=radiogroup]`, each stop a `label.pg-reach-stop` holding a radio named `site_level[view]` and so on, with today's values 0 to 3. `--pg-reach-at` is the chosen stop, `--pg-reach-stops` their count.
- Rail: 30 px high, radius 15, ground `--pg-surface-inset`, a 1 px inner line. A stop is 58 px wide; its dot 6 px.
- Closed (stop 0): no fill; the knob gray (`--pg-surface-2`, a 1 px line) with `bi-lock-fill`.
- Open: the knob 24 px on the accent gradient (`--pg-accent-1` to `--pg-accent-2`) with the audience's icon at 12 px (`bi-person-check-fill`, `bi-people-fill`, `bi-globe2`). The fill runs from the left to the knob, 3 px inside the rail: accent at 16 %, its line at 34 %. A passed stop's dot is the accent, the others `--pg-fg-3`.
- Pointed at: the stop's dot 10 px and `--pg-fg-2`; its tooltip the level's full name ("Named people", "Every signed-in member"), which a screen reader reads too.
- Keys: Tab enters the scale; Left and Right change the stop, Home and End go to the ends. Focus: a 2 px accent ring 2 px off the knob.
- Three stops: the rail is three quarters wide and stands at the left; under the head's "Everyone" nothing is drawn.
- It joins the Design examples screen in this step's PR, in each of its states.

## On a phone (board 6)
- The scale is 184 px wide (a stop 46), row padding 12 px; the sentence and what opens under a row take the full width.

## The script
- A stop chosen turns the row at once: sentence, picker, captcha, as the inline lines of `workspace_wtables.php` do for the selects today. They move into `assets/js/pg_data_site_tab.js`.

Related: docs/memory/plans/data-site-access-redraw.md, docs/memory/plans/data-site-access-redraw-parts.md, docs/memory/workspace/data-site-access-drawing.md
