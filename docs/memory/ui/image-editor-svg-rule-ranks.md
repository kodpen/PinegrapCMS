---
name: image-editor-svg-rule-ranks
description: How a cleaned SVG keeps the order of its style rules (element < class < id): a class or id rule is written twice, bare for use copies and under the root's id; why not :where(); old files (#18804)
module: svg_sanitize
---

## How does a cleaned sheet keep the order of its rules?
- `pg_svg_sanitize_selectors()` raises every rule by the same rank, one id (the root's), so the source's order holds: `text` becomes `#root text`, `.big` becomes `#root .pgsvg-…-big`, `#star` becomes `#root #pgsvg-…-star`.
- A selector whose every compound names a renamed id or class is written a second time, bare and just before (`.pgsvg-…-big{…}`): what a `<use>` draws matches only selectors inside the use's own tree.
- An element rule (`path{…}`) is never bare, so it does not reach what a `<use>` draws; it did not before #18804 either.
- A rule under the root's own id (`#logo rect`) names it twice (`#root#root rect`), so it stays above a class rule. A rule on the root alone (`#logo`) is not raised.
- A first compound of classes the root itself carries (`.dark .big` with `<svg class="dark">`) is also written on the root (`#root.pgsvg-…-dark .pgsvg-…-big`): under the root it would match nothing.
- Symptom before #18804: an element rule (`#root text`, rank 1,0,1) beat every class rule (`.pgsvg-…-big`, 0,1,0), so colours and sizes set by class were lost.

## Why not :where(#root) text?
- The canvas's cleaner (`pg_image_editor_svg_selector()`) and the server drawing (`pg_image_draw_svg_plain()`) take only plain selectors: the first drops such a rule, the second refuses the drawing.

## Why are the two forms two rules, not one list?
- ImageMagick's own SVG reader takes the text before `{` as one class name, so `.a, #root .a{…}` would lose the class it reads from `.a{…}`.

## How does a cleaned file come through unchanged?
- A root id with the sanitizer's prefix (`i<n>-` of a canvas import allowed) says the sheet is cleaned: a rule under it keeps the rank it has. A rule repeated right after with the same declarations and at least the same selectors replaces the one before, so the second form is not added again.

## What about files cleaned before?
- Their class rules get the second form when they are cleaned again (opened, saved or drawn by the server); until then the stored file draws as it did. A rule that was written under the root's own id had already lost that id's rank and stays with the element rules.
- Tests: `tests/svg_sanitize_rank_test.php`.
