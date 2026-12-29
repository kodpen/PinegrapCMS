---
name: decisions-made-product-471
description: Decisions made, product part 471 (2026-12-29, architect): the free space an update asks for, a warning and never a refusal, a table left on MyISAM for lack of room is told openly
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-470.md`.
- All of this part is the architect's, ruled on 2026-12-29 on the update trial of a large shop: 200,503 orders and 601,251 order lines, from 2026.3.1, site and database on one disk (#23593 holds its script and figures). None changes the schema.

## How much free space does an update ask for?
- 350 MB for the files; where the database is on the same disk, six times the size before the update of its largest table besides. The sentence the release notes carry: `release/release-notes-lines-update.md`.
- With 350 MB and three times that table the trial's update still ended by itself with the data whole, but `orders` stayed on MyISAM. That outcome is accepted. It is not the figure a text asks for: a text asks for what a whole update needs.
- Not measured: a table that is InnoDB before the update (reasoned at three times its size), a shop with a large `contacts` table, MySQL 5.7 and 8 at this size.

## Does the Update screen refuse when the space is short?
- No, it warns: the database may be on another disk, which the site cannot read. `pg_update_disk_enough()` goes on refusing for the package's own files alone.
- The screen's "Free space" line comes after the files are replaced, so it compares the free space with the database's part alone. Below that it says what follows: a table may stay in the old format and is moved later on the Database Engine screen.
- An upgrade that stands still on a full disk names the cause on its screen (#23588). In the trial it stood at 58 % with 350 MB free and the screen said only that the upgrade was running; no data was lost, and it went on after room was made and "Follow the upgrade" was pressed.

## How is a table left on MyISAM told after the update?
- A table whose conversion failed is a `do` note (`platform/update-screen-notes.md`): open under "To do after this update", with the table, the reason in words and what to do on the Database Engine screen. MySQL 1114 reads as no room on the disk; another error as the server having refused it, its number stays in the log.
- A table left by design, over 250,000 rows or 128 MB (`data/table-engines-and-row-size.md`), stays in the folded list, on a line of its own with that reason.
- Why: both stood on one line of the folded list without a reason, and the page was green.

## What else did the trial meet?
- A request to `api.php` that runs while the files are replaced ends in a 500 (#23595). The update goes on and no data is touched.
