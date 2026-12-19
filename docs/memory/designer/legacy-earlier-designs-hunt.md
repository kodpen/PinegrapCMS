---
name: legacy-earlier-designs-hunt
description: Bug hunt of the "Designs moved earlier" card (LE11): a design a running move makes left out, Convert pressed once; what read clean and what was left
module: legacy_earlier_designs
---

## What was fixed?
- A style moving alone is a Legacy design after the run's design step while its frame is split only at the frame step: in between the card listed it as "Moved before page content went into the pages" with "Send back to classic, then move again". `pg_lte_designs()` now leaves out `pg_lte_running_ids()` (the styles a run moves alone, each set's design once made; not a design converted as an earlier one).
- Convert in the dry run drawer had no script when no page type converts: a double press posted twice and the second came back with "A move is already under way." although the run had started. The drawer prints `pg_ltd_convert_script('ltd_earlier_convert')` whenever Convert shows, and the script's `send` disables the button before `form.submit()` (the main Convert gets that too when its script prints).

## What read clean?
- `pg_lte_holds_page_region()`: empty, null and list trees, a nested region, a placed component not entered (the census lists every component walked, nested ones too).
- The dry run and the run read the same pages (`pg_designer_load_pages(id, '', true)`), skip the same held pages (any live lock, as `pg_collab_may_edit_page('', id)`), read layout file drops first and the design's layout override; neither enters a component made before the run.
- `pg_lte_run_start()`: role above 1 refused, both move cursors checked, a design moved before the split refused; the POST passes `validate_token_field()` first. Names escaped with `h()`, texts in `lang()`, `db_items()` never returns false, no Legacy design draws nothing and no warning.

## What was left?
- Region nodes in a design's frame parts ("Main top"): the census counts them, but the earlier run has no `frame` step and its `page_parts` step enters only components made in the run, so such pages stay "N pages left" with nothing to convert (#17046).
- The main Convert prints its script only when a page type converts, so a double press there without page types still posts twice (#17047).
