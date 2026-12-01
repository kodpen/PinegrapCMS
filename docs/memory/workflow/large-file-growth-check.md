---
name: large-file-growth-check
description: The no-growth rule for the six very large files many PRs hold at once: a new feature goes to a file of its own; tools/check_pr.php warns above 50 added-minus-deleted lines (PR LF2)
---

## Which files take no new feature?
- `assets/js/style_designer.src.js`, `assets/css/backend.src.css`, `assets/css/style_designer.css`, `assets/js/workspace.js`, `includes/fn/output.php`, `assets/js/pg_image_editor_model.js`.
- Chosen by the census: over 8,000 lines and held by two or more open PRs at once (`large-files-proposal.md`, `large-files-census.md`). The list is `check_pr_no_growth_files()` in `tools/check_pr.php`; a test fails when a listed path is missing, so a rename updates the list.
- Not listed: `backend.src.js`, `ecommerce.php`, `view_folders.php`, `product_builder.php`, the open version's migration file. The census runs again when another large file is held by two PRs at once.

## What does the rule ask?
- A new feature lives in a file of its own and the listed file gets only the line that joins it. Where it goes per file: `large-files-proposal.md` ("Where does a new feature go instead?").
- A step that must change a listed file's old code moves the area it touches out first, where a seam exists.
- A fix stays where its fault is: the rule is about new features, never a reason to leave a fault.
- It is a working arrangement of the sessions, not an owner decision.

## What does the check do?
- `tools/check_pr.php` prints `WARNING: <file> grows by N lines, above 50` (a `Large file` annotation on CI) when a branch makes a listed file longer by more than `PG_CHECK_PR_GROWTH_LIMIT` (50) lines, added minus deleted. One figure for every file.
- A warning, never a failure. The PR body then says why the file grew (a fix, a stylesheet with no source split yet).
- Merge trains, `development`, `main` and Dependabot skip it, as they skip the size check.

## Why?
- A file's cost is not its length but how many PRs hold it at once: in November 2026 the designer core was changed by 284 commits in a week and trains kept settling conflicts in it (`plans/large-files-no-growth.md`).

Related: docs/memory/workflow/working-mode.md, docs/memory/workflow/large-files-proposal.md, docs/memory/plans/large-files-no-growth.md
