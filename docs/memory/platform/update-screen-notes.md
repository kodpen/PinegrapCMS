---
name: update-screen-notes
description: What the Update screen shows of the steps' notes after an update that went well: "To do after this update", the folded "What changed on this site"; the kinds work, tell and do of install_note()
---

## Which notes does the screen show after an update that went well?
- "To do after this update": a warning notice between the green Result line and the buttons, one line a note, only when the run wrote one.
- "What changed on this site" with its count: folded under the buttons, the newest version first, its number as a heading, scrolling inside a fixed height. No such note, no line.
- Technical lines ("already exists") stand in neither. Under an error all notes of the version that stopped stand, as before.
- Until #22405 the browser received the notes and printed them only under an error, so nobody read them.

## How does a note get its kind?
- The second argument of `install_note()` (`includes/migrations/runner.php`): `tell` when left out, `do` for a to-do, `work` for a technical line. `install_ran()`, `install_skipped()`, `install_undone()`, a pause and "already applied" pass `work`.
- A to-do tells the operator to do, check or enter something, or says what was not done and what to do about it. "Can now … under Settings" and "off until switched on" are none. In doubt it stays unmarked.
- `tell` is for what an owner can notice or use on a site that runs already, in a short sentence without the name of a table or function. A new table or column, an index, and a feature the changelog names by itself are `work`. Every sentence is translated into each language of the panel, so 2026.11.0 stays under 150.
- Both go through `lang()` with their Turkish; the test refuses one that does not. Where only some sites are concerned the step asks: a repeating invoice still on an earlier day, click counting that is on.
- A released version's notes count as `tell`; its file is not touched for a kind.

## How does the screen say that a table stayed on MyISAM?
- A move that failed is open under "To do after this update", one line a reason with every table and a link to the Database Engine screen: no room on the disk (MySQL 1114, 1021, a disk error by its text), or the server refused it (any other error; its number is in the PHP log). A copy that was cut stands there with its own sentence.
- One left by design (over the size limits, too wide) is a line of its own in the folded list with its reason. Before #23590 one folded line a group named both kinds alike.
- `install_move_to_innodb()` tells it with `install_tell_left()`; for the kinds `room` and `refused` the text is the table's name. `pg_install_told_still()` drops a table that is on InnoDB by now: a paused version runs its step again.

## How do the notes come together?
- `includes/install/told.php`. The screen applies one version per request and a paused version runs again, so each request joins what it said into `data/temp/upgrade_notes.json`, each text once. The first request of the next update starts the file anew.
- A request asked again after a cut answer finds them all there. With a `data/temp` that cannot be written, only the last request's notes are shown.
- `pg_install_told_shown()` says what is shown and in which order. A text the result names under the steps left undone is not said twice.
- The script puts the two parts into the result that already stands (`pg_upgrade_told()`); the streamed form and the page without a script draw them with it.

## Which places show none?
- An installation and a restored backup, the result drawn from the progress file after a cut installation, and the upgrade from the command line or by the secret address.
- Nothing keeps a to-do after the screen is closed.

Tests: `tests/update_screen_told_test.php`.

Related: docs/memory/platform/install-run-screen.md, docs/memory/platform/install-other-states.md, docs/memory/release/how-to-add-migration.md
