---
name: maintenance-scan-ms3
description: Plan maintenance-scan, step MS3 in detail: the tick boxes, Fix the selected, the confirm with its effects, the panel action that runs each ticked fix, results, refusals, tests
priority: 6
---

## What is built?
- A tick box on every line whose fix kind is `safe` or `asks` and that the person may fix; the bar above the list; the confirm; the `api.php` action `maintenance_scan_fix`; each line's result. Screen: `maintenance-scan-screens.md`.

## Which lines are ticked when the list is drawn?
- `safe` ticked, `asks` unticked, `none` with no box (`maintenance-scan-problem-rule.md`). A redraw after a scan keeps the person's own ticks for lines still there.
- "Select all" ticks only lines that have a box; "Select none" clears them. The count ("4 selected") and the button's number follow every change; at 0 the button is off.

## What does the action do?
- It takes the ticked ids and the token. For each id it reads the line again from a fresh scan result: an id no longer open answers "Already settled"; a fix above the person's role is refused; a kind `none` is refused; `file_server_config` is never quarantined.
- It runs `safe` fixes first, then `asks`, one after another, and answers a result a line: fixed or not, with the fix's own message.
- It calls what the single buttons call, never a copy: the job behind `server_config_repair`, `pg_write_permission_repair()`, the job behind `ca_bundle_update`, the table repair of the deep check, `pg_security_finding_act()` for Quarantine and Ignore, Clean Up's delete once MS4 has landed (until then that line has no box).
- A grouped line runs its findings one by one; Ignore asks one note for the group first ("Why are they ignored?", 255 characters, `pg_security_note_clean()`); without a note nothing is ignored.
- It works inside a time budget: what it did not reach is answered as "Not run yet" and the client sends those ids again by itself.
- Afterwards `pg_system_status_forget()`; each fix writes its own Site Log line as today, and one line records the run with its counts.
- POST only, token checked, Manager and above; a GET changes nothing.

## What does the confirm say?
- It opens only when a ticked line is `asks`. Copied from "Confirm with its effects" (`.pg-effects`): a red line for each file that moves to quarantine or is deleted, a green line "Safe fixes run as they are", a blue line "A quarantined file can be put back with Restore". The danger button names the count ("Fix 4 problems"); Cancel is quiet.
- Only `safe` lines ticked: no confirm.

## What must not be skipped?
- Nothing unticked is touched: the action fixes exactly the ids it was sent and never "the rest of the safe ones".
- The ticks are read from the request, never from the stored state.
- A fix that fails leaves the others running and says why in place ("Could not be fixed" and the reason); the line stays in the list with its box.
- A fixed line leaves the list at the next draw; the head's count and the row's pill follow at once.
- Two people fixing at the same time: the second gets "Already settled" for what the first fixed, no error.
- Keyboard: the boxes, the bar and the confirm are reachable in order; the result is announced (`role="status"`).

## Tests?
- The pure plan of a run (ordered ids, refused ids with their reason) for: all `safe`; one `asks` among them; an id of kind `none`; a role below; an id that is gone; a group. Red first.
- The run on a sandbox: plant a missing rule and an unknown PHP file, tick both, confirm, see both results; "Screen check" at 1440 and 390 px, light and dark, with the confirm open.

## Done when?
- The tests and the screen check are in the PR, and its body lists each fix with the function it calls.
