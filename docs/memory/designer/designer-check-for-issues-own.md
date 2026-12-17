---
name: designer-check-for-issues-own
description: Check for issues, its own checks (DSO5): Classes defined nowhere with Remove the class, Inline styles with Move into a class and Move all, what is never listed, undo
---

## What do Classes and Inline styles list? (DSO5)
- Classes (`classFindings(tree, defined)`): each class a page element's `cssClass` carries that no canvas stylesheet defines; `defined` is read by `_isDefined()` from every `canvasDoc.styleSheets` rule (design sheets, the library, User Styles, `@import`, `@media` and nesting), skipping the editor's `sd-canvas-css` / `sd-iframe-css` and Google Fonts.
- The selectors are read as the browser writes them (`selectorText`), so a class starting with a digit comes as `.\32 col`: `definedClasses()` takes an escaped first letter's whole number and its ending space, as the clean-up finder's PHP reader does; before #15691 it read `2` and listed `2col` as defined nowhere. An escape past U+10FFFF, a surrogate or zero reads as U+FFFD.
- One unreadable sheet (cross-origin): no class listed, "This check could not run on" every page.
- Never listed: the clean-up finder's state classes, `pg-`, `bi`, `bi-`, `software_`, `sd-`, a name with `{ } < > $ %`, a bound class, a `shared_ref` (its tree is not the page's). A `pgs-` class whose rule is gone is listed.
- Inline styles (`inlineFindings(tree)`): an element whose `_attrs` `style` is written and at least one of whose declarations can move without changing the look (`designer-check-for-issues-inline-move.md`); never a token or code (`{ } < >`), a bound `style`, a `shared_ref`. Prop-derived inline values (font family and the like) are options, not listed.

## What do their buttons do?
- "Remove the class" drops the class from the element (`withoutClass()`). "Move into a class" appends the declarations that can move after what the element's custom style class already holds (`movedBody()`, so they keep winning), writes it with `PgCustomStyle.write`, gives a `pgs-` class the first time (`K._sdNewCustomStyleClass`) and keeps only the staying declarations in `style`, none: the entry is dropped (`moveInto()`).
- A class another element carries (a copy shares it) is split first (`PgCustomStyle.split`), so only the moved element takes the declarations; before the open-items hunt they went into the shared rule and "Move all" gave every copy the last one's values. "Move all" (Inline styles, two rows or more) does every row.
- One undo step a page through `K._sdPageEdit`; other pages first and the open page last, so its step's snapshot of User Styles already holds the other pages' rules and undoing it takes back only its own (another page's undo is tree only and leaves an unused rule). A fixed row leaves the list and its count; a node gone since the check: a toast, nothing changed.

Test: `tests/designer_issues_test.php`. The window: `designer-check-for-issues.md`.
