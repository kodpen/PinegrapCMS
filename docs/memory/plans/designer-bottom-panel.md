---
name: designer-bottom-panel
description: Plan (owner 2026-12-05): the Page Design Studio's bottom panel drawn anew: parts by its own width, heads never cut, a Console tab with the canvas page's errors and a line; steps BP1-BP5
priority: 6
---

## What is asked?
- Owner (2026-12-05): "bu alt kısımları tekrar mı çizsek", "styles alanı ekran dışına çıkıyor gördüğün gibi arama aktar ve oku ekran dışında", "canvasın console hatalarını da yakalayan bir sekmesi olsa styles alanında, console kod yazabilsek nasıl olur?".
- His choice (poll 50): "Yana sabitleme olmasın": the panel stays at the bottom, the parts by width and the Console with its line are built (`workflow/decisions-made-product-166.md`).
- Issue #13607 (the Styles head runs out of its part): its stylesheet part is PR #13618; BP1 does what that PR left for the script.

## Where is it drawn and described?
- The drawing, with which board is which step: `designer/designer-bottom-panel-drawing.md` (boards P1 to P7; the owner chose on it).
- In words, with the English labels: `designer-bottom-panel-parts.md` (BP1, BP4) and `designer-bottom-panel-console.md` (BP2, BP3).
- How the canvas page's console and errors are caught, measured on the real editor before this plan: `designer/designer-canvas-console-capture.md`.

## Which steps are there?
- BP1 (M, `free`) The parts and the heads: the widths and floors, the forms by the panel's own width, the third part's tab head, the tools row; the narrow Styles head leaves; the rest of #13607.

- BP2 (M, `free` after BP1) The Console tab's list: the hook in the canvas document, the rows, the filter, Clear, the empty state, the count on the tab, "Page loaded again".

- BP3 (M, `free` after BP2) The Console's line: run on the canvas page, the result rows, the history, the first paste, who has it.

- BP4 (S, `free` after BP3) The count outside the tab: the shut strip's fourth word, "2 errors" in the status bar, the Console in the docked form under 992 px.

- BP5 (S, `free` after BP4) Close-out: the lasting rules into `designer/` (`designer-bottom-panel-heads.md` corrected, the Console's own file), the plan files deleted.

## Who builds it, in which order?
- This plan's holder, the architect, marks lines `free`: a step is a coordinator's to give out only once its line above carries that word.
- Every step changes `assets/css/style_designer.css` and `assets/js/style_designer.src.js`: each waits for the one before it. Beside another open PR the files are held by function and rule block (`workflow/held-file-bundled-sources.md`): a step waits only for a PR that changes the bottom panel's own.
- One worker and one PR a step, titled `[plan:designer-bottom-panel] BP<n> — <topic>`.
- Sizes: S about 300 product lines, M one PR.
- Every new text goes through `_sdT()` or `lang()` and `php tools/tr_add.php`; the bundles are built by the landing, never by a PR.
- BP1 to BP4 draw on the editor's screen: each opens it on a sandbox at 1440, 1280 and 1024 px of window with the side columns open and shut, light and dark panel, and fills the PR's "Screen check". A width form is reached by dragging the window or opening a column, never by a forced class.
- A step fixes what it meets on the panel (`workflow/screen-step-fixes-what-it-meets.md`).
- The PR of BP3 names the changelog line: `[NEW] Added a Console to the Page Design Studio: the messages and errors of the page being designed, and a line that runs JavaScript on it.`
- No schema, no setting, no server call: nothing of this plan is stored but two `localStorage` values a browser keeps (the open tab, the paste question answered).

## When is it built?
- Owner (2026-12-05): he asked for it and chose its form the same day; priority 6. It starts when the two files are free.
