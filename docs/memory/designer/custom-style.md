---
name: custom-style
description: Per-element custom style: a User Styles rule keyed by a pgs- class, pg_custom_style.js, the Styles "This element" card and Attributes css row, Split, where it is off
---

## What is a custom style?
- One User Styles rule, `.pgs-xxxxxx { … }` (`pgs-` and six of `a-z0-9`), and that class on the element. Extra CSS stays in User Styles, never in the style attribute ([[designer-block-style]]). Export keeps the rules like any other.
- The base rule is the one whose selector is the class alone, outside `@media`. A new base rule goes before the class's `@media` rules (they keep winning at their widths), else at the end.
- That place is the start of the outermost at-rule holding the class's first `@media` rule (`atRuleStart()`, a scan skipping strings and comments that counts only a top-level `@`). Fixed in #12464: the last `@` before the rule was taken, so an earlier `url(hero@2x.jpg)` in the same `@media` got the new rule spliced into it, and an `@media` inside `@supports` got it inside the `@supports`, where it was not read back.

## What does assets/js/pg_custom_style.js do?
- `window.PgCustomStyle`, pure, carried by the designer page; it edits the text through PgUserStyles ([[user-styles-card-edits]]). `classOf`, `newClass(taken, rand)`, `find`, `body` (one declaration per line), `write(text, cls, value)`, `split(text, cls, next)`, `users(classLists, cls)`, `warnings(value)`.
- `write` ends each declaration with `;` when the next line starts a new one (a name with digits or `_` too, `--space-2`: before, that line got none and both were dropped, #15753), before a closing comment; keeps a list that goes on over lines, removes the rule for an empty value and refuses a brace outside strings and comments (`brace`), which would end the rule early.
- `warnings`: `important` (allowed, with a note that it beats Bootstrap classes and the theme), `brace`.

## Where is it edited?
- A "This element" card above element.style (`_sdCustomStyleCardHtml`): a growing textarea with the light dropdown (`style` kind, [[style-fields]]), written on `change` (blur) by `_sdWriteCustomStyle()`: `_sdMayEdit`, the design lock, one `saveState()`, the class added the first time, the rule written, `render()`. Emptied, the rule goes and the element drops the class. A rule-only change does not touch the tree.
- The same field (`_sdCustomStyleFieldHtml`, `_sdBindCustomStyle`) is the Attributes panel's `css` row below `class` (`_sdCustomStyleRowHtml`); there only the User Styles lock is drawn on the row, the panel draws its own.
- Locked with `_sdPanelLock` at content level (User Styles are never editable there, [[designer-content-roles-panels]]). Hidden while Find filters the panel.

## When is it shared or off?
- A copied element keeps the class and so shares the rule; the card says "N elements use this style" (every page's tree) with Split (`_sdSplitCustomStyle()`: a new class, one undo step).
- Split copies the base rule, then in order each rule of the element's own outside any at-rule or in an `@media` alone: the class alone or with pseudo-classes and a pseudo-element (`ownSelector()`: a state's `.pgs-x:hover`, its line fallback, `::before`, a screen size's rule). Not copied: a descendant, a list with another selector, an empty rule, `@media` inside `@supports` ([[custom-style-split-hunt]]).
- Off, with the reason shown, for a component placement and inside a system widget or a shared component (`_sdCustomStyleOff()`): their trees are not the page's.

## Which choices are the owner's?
- Owner (2026-10-24): a growing textarea with the light dropdown, no CM6 in panel inputs; off inside shared components and system widgets with the reason shown.
- Defaults the owner may change: `pgs-` + six characters, a copy shares the rule, Export keeps the rules, `!important` allowed with a warning.

## How is it tested?
- `tests/designer_custom_style_test.php` (Node with pg_user_styles.js), `_sdCustomStyleOff()` on stand-ins. The card and row are DOM work, not unit tested.
