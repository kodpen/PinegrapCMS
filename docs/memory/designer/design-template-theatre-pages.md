---
name: design-template-theatre-pages
description: Theatre 2.0.0 (theatre-2): home, season, a production's page, visit and hire on the Theatre blocks and Spaces to Hire; builders, data, motion, what the preview cannot draw, tests
module: designer
---

## What does 2.0.0 draw?
- Home: Curtain Up (dark band, the production of `$company`, its stage with drapes and an evening's running order), the Season Playbill (`home_productions`), Coming Up, Cast and Creatives, Seat Plan, Off the Stage (learning and hire side by side, `$offstage`), testimonials with Google reviews, news. The figures row, the genre cards and the three story bands left the home; the genre cards stay on About.
- Season: the filters, then `season_list` drawn as the playbill. Production (`production_detail`): a dark Curtain Up band whose stage holds the bound `photo_1`, then cast, photos and the box office card; the page adds the Seat Plan under the performances.
- Visit: the Seat Plan is the Tickets section (`#th-tickets`), the concessions follow as cards (`#th-concessions`, the plan's second button). Hire: Locations (Spaces to Hire) a card a space, "Quote on request" in place of a day price.
- Learning and What's On: motion only.

## Where are the builders?
- `parts.php`, end: `$fx`, `$rise`, `$fade_in`; `$th_eyebrow`, `$th_second`, `$th_time`, `$th_clock` (clock time plus minutes, wraps midnight), `$th_fact`, `$th_stage($picture)`, `$th_curtain()`, `$th_seats($prices, $id, $topics, $class)`, `$th_cast()`. `productions.php`: `$th_play()` (a playbill line, needs `$th_page_link`) and `$production_grid`. `$production_card` and `$space_card` are gone.
- Rules ship by `pg_design_template_user_styles(array('theatre-curtain', 'theatre-season', 'theatre-seats', 'theatre-cast', 'locations-spaces'), …)`; the unused `pth-hero` rule was removed.

## Where does the data come from?
- `$company` (cast and creatives as role/name pairs, the director's note, `note_by` an index of `$people`): page content, not the Productions form, whose cast is lines of words.
- The running order: doors 45 minutes before the first performance's curtain of that production, the interval and curtain down from its `interval` and `minutes`.
- The seat plan's levels are the shop's listing `$prices` names ([[design-template-theatre-shop-prices]]); `$spaces` carries `area`, `layout`, `amenities`.
- A playbill line's number is `__loop_index` (per printed page; [[widget-loop-position]]).

## What could the editor or preview not do?
- `design_preview.php` leaves the production page out (a record page); it was drawn on the sandbox with a throwaway script calling the same preview functions.
- The canvas repeats the sample line, so every playbill line shows 1 there; the number fills on the site.
- The curtain's load effects show on the canvas only with Play.

## Which test covers it?
- `test_theatre_assembly_pages_on_theatre_blocks`: version, each `pg-` block rule ships, `_fx` kept by `pg_fx_normalize()`, one h1 and motion a page, labels, home search ids, running-order times, the cast's names, hidden drawings, nine lamps, three levels and ten rows, the playbill's `__loop_index`, the bound stage photo.

Related: [[design-template-theatre]], [[designer-blocks-theatre]], [[design-template-own-look]]
