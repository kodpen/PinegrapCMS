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

- LF3 (S) after LF2: the bundle lists out of `includes/fn/output.php`. `pg_js_bundles()` and `pg_css_bundles()` read one list file a bundle, one source a line, as `pg_designer_part_files()` reads parts; the image editor's and `pg_dash`'s lines become one source a line. The module is not named `bundles.php` (product bundles). Proof: `build_js.php --check` and `build_css.php --check` build the same bytes.

- LF4 (M) after LF3: `backend.src.css` from several sources in order. The `.min.css` is built from a list as the scripts are; `src` mode prints one `<link>` a source; tests and tools get one reader of the joined text, and the tests that read the path move to it. `private_label.php` compares against the stylesheet's URL and keeps working. Proof: the first build equals today's `backend.min.css` byte for byte, before any rule moves; no rule is moved or changed in this step.

- LF5 (S) after LF4: `style_designer.css` the same way, and a designer part may name a stylesheet loaded with it. Close-out: the seams and where a new rule goes into `core/css-bundles.md` and `workflow/large-files-proposal.md`, this plan deleted.

- Architect (2026-12-01): the main menu rows of `output_menu()` from a list is not a step of this plan; it is looked at again when the menu is next changed by a plan.

## What is not covered?
- The designer core's own split: after the launch.
- The editor libraries: `ui/rich-text-editor-library.md`.

Related: docs/memory/workflow/working-mode.md, docs/memory/workflow/claim-work.md, docs/memory/workflow/after-launch-roadmap.md
