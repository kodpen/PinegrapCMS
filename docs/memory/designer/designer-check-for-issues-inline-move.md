---
name: designer-check-for-issues-inline-move
description: Check for issues, Inline styles: which declarations "Move into a class" moves and which stay in style so the look never changes (#15897), the specificity reader, no !important
---

## Which inline declarations move, and which stay? (#15897)
- "Move into a class" never changes the look in any state. A declaration moves only when no canvas rule would beat `.pgs-xxxxxx` for it: a rule without `!important` on the same property or a shorthand/longhand of it (`overlaps()`), matching the element with its states (`:hover`, `:focus`, `:active`, `:checked` and the like) taken as true, and stronger than one class, or one class and later than the class rule (`cascadeAfter()`).
- Before #15897 everything moved and a button's inline `background-color` lost to `.btn:hover` (0,2,0), an active nav link's `color` to `.navbar-nav .nav-link.active` (0,3,0).
- Counted as stronger (the declaration stays): `:is()`, `:not()`, `:has()`, `:where()`, nesting, `:nth-child(… of …)`. An unreadable sheet: nothing listed, the group says the check could not run. A `!important` rule does not count (it beat the inline value already), nor a pseudo-element's rule; an inline `!important` meets only `!important` rules.
- The element is matched in the page's own markup (`generateHTML()` with a probe attribute, parsed by `DOMParser`), not on the canvas, whose wrappers break child combinators; an element not written there keeps its style and is not listed.
- The declarations that stay keep the `style` attribute; the row's hint says how many stay. Pure parts in `pg_design_issues.js`: `specificity()`, `complexSelectors()`, `overlaps()`, `cascadeAfter()`, `staying()`, `styleText()`.
- Architect (2026-12-17): no `!important` (it would beat the class's own `@media` lengths and the Spacing box, and a Bootstrap `!important` utility that won before), no stronger selector (`PgCustomStyle` keeps one rule under one class). The Spacing box's `moveInline()` is outside this rule.

Test: `tests/designer_issues_test.php`. The rest of the check: `designer-check-for-issues-own.md`.
