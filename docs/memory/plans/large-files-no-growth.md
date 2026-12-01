---
name: large-files-no-growth
description: Plan (architect 2026-11-30, from a proposal the owner asked to be examined): the few very large source files take no new feature code and shrink where they are touched; LF1 to LF3
priority: 5
---

## What is asked?
- A proposal the owner asked to be examined (2026-11-30): "Yeni özellik hızını bir süre düşürüp büyük dosyaları modüllere bölmek".
- The architect answered: no general slow-down; a file is split where pull requests meet in it, when it is touched; the designer's core after the launch. Owner (2026-11-30, the architect's window): "Önerilerine katılıyorum."
- Measured that day over the seven days the checkout holds (3,602 commits): `assets/js/style_designer.src.js` (101,387 lines) was changed by 284 commits, `assets/css/backend.src.css` (40,282) by 119, `includes/fn/output.php` (8,652) by 89, most of them in `pg_js_bundles()`, `assets/js/workspace.js` (35,081) by 56.
- The large PHP screens are quiet: `includes/fn/ecommerce.php` 18, `view_folders.php` 13, `product_builder.php` 5. The architect's first thought, the large PHP files first, was aimed at them and is dropped.
- So a file's cost is not its length but how many pull requests hold it at once (`workflow/claim-work.md`).

## Which rule holds after it?
- A listed file takes no new feature: the feature lives in a file of its own (a designer part, a bundle's source, an `includes/fn/` module, a stylesheet source) and the listed file gets only the line that joins it.
- A step that must change a listed file's old code moves the area it touches out first, where a seam exists.
- `tools/check_pr.php` holds the list and warns when a pull request makes a listed file longer by more than the figure LF1 proposes.
- It is a working arrangement of the sessions, not an owner decision.

## What must it never do?
- Stop a fix: a fault is fixed where it is; the rule is about new features.
- Rewrite the designer's core now: it is one closure, 325 test files read it by name, and it is the editor the launch shows. Its own split waits until after the launch (`workflow/after-launch-roadmap.md`).
- Move code without proof: a moved function or rule is the same text, and a split stylesheet builds the same bundle as before.

## Which steps? (each waits for the one before it)
- LF1 (M) census, nothing built: over a month of history, fetched for it, per large file: what entered it (a new feature, a fix), which seam it has, what reads it by name (tests, tools). It proposes the list, the figure and, where a seam is missing, the step that makes one: `backend.src.css` built from several sources in order, the bundle lists moved out of the file every new script edits. Written to `workflow/`.

- LF2 (S) after LF1: the list and the warning in `tools/check_pr.php` with its tests; the rule into `workflow/working-mode.md`.

- LF3 and on: the seam steps LF1 proposed, written here by the architect.

## What is not covered?
- The designer core's own split: after the launch.
- The editor libraries: `ui/rich-text-editor-library.md`.

Related: docs/memory/workflow/working-mode.md, docs/memory/workflow/claim-work.md, docs/memory/workflow/after-launch-roadmap.md
