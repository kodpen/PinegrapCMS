---
name: large-files-no-growth
description: Plan (architect 2026-11-30, from a proposal the owner asked to be examined): the few very large source files take no new feature code and shrink where they are touched; LF1 to LF5
priority: 5
---

## What is asked?
- A proposal the owner asked to be examined (2026-11-30): "Yeni özellik hızını bir süre düşürüp büyük dosyaları modüllere bölmek".
- The architect answered: no general slow-down; a file is split where pull requests meet in it, when it is touched; the designer's core after the launch. Owner (2026-11-30, the architect's window): "Önerilerine katılıyorum."
- Measured that day and by LF1 over a month: `workflow/large-files-census.md`. The large PHP screens are quiet, so the architect's first thought, the large PHP files first, is dropped.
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
- LF1 and LF2 are built: the census and its proposal (`workflow/large-files-census.md`, `large-files-proposal.md`), the list and the warning (`workflow/large-file-growth-check.md`).
- LF3 is built: the bundle lists out of `output.php` (`core/asset-list-files.md`, #12675).
- LF4 is built: `backend.min.css` from the sources `includes/asset_lists/css/backend.txt` lists, `src` mode one `<link>` a source, the reader `pg_css_bundle_text()` for tests and tools; no rule moved, the build byte for byte the same (`core/css-bundles.md`).

- LF5 (S) after LF4: `style_designer.css` the same way, and a designer part may name a stylesheet loaded with it. Close-out: the seams and where a new rule goes into `core/css-bundles.md` and `workflow/large-files-proposal.md`, this plan deleted.

- Architect (2026-12-01): the main menu rows of `output_menu()` from a list is not a step of this plan; it is looked at again when the menu is next changed by a plan.

## What is not covered?
- The designer core's own split: after the launch.
- The editor libraries: `ui/rich-text-editor-library.md`.

Related: docs/memory/workflow/working-mode.md, docs/memory/workflow/claim-work.md, docs/memory/workflow/after-launch-roadmap.md
