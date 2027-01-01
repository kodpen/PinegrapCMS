---
name: import-pages-without-design
description: Import from another platform: pages it will refuse (no design on the site, or a manager's import), how the check says it, and what happens when a design is made afterwards
module: importers
---

## Which pages does the import refuse?
- All of them, when the site has no design made in the designer (no style with `style_layout = 'visual_designer'`), and when the person who uploaded the file is neither a designer nor an administrator.

## What does the check say of them?
- They stand under "Cannot be placed", not "New"; the first items carry the reason in their Note (#21216). Before, the check promised them as new and the run counted each as failed.
- No design: a warning above "Where it goes" says for how many pages and where a design is made, with a link to the Page Design Studio for a designer or an administrator (#24307). The card "Cannot be placed" leaves that row out, so it is said once; a manager's import keeps its row there (`import-check-groups.md`).
- The warning goes while "Leave the pages out" is chosen (`data-pg-import-while`); the note under the counts then names the choice, and so does the report: `pg_import_precheck_page()` asks for the choice first.
- The number is `dry.no_design` (count, reason) in the import's report JSON (`pg_import_no_design()`, `includes/fn/import_check.php`).

## What if a design is made after the check?
- Opening the import again checks the file again when the site got its first design, or lost its last one, since (`pg_import_check_design_changed()`), at most 20 seconds. An older check without `no_design` stays as it was.

## Which function do the check and the run share?
- `pg_import_precheck_page()` asks `pg_import_page_refusal()` (`includes/import/write_page.php`), the same function the page writer asks, so the two cannot differ. `pg_import_precheck()` hands the check the import's row as its second argument.
- The folder is chosen after the check; it plays no part, since a page falls back to any design of the site.

## Do the check's numbers and the report's agree?
- The run asks the same function before the writer (`pg_import_write()`) and skips the item with that reason, so the check's and the report's numbers agree (#21216). The report's columns are Made, Already here (`seen` in the counts), Skipped, Failed, in the wide column (they do not fit the status column); a run counted before `seen` keeps Made, Skipped, Failed.

Related: docs/memory/platform/import-screen.md
