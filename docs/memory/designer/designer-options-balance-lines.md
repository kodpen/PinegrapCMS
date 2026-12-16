---
name: designer-options-balance-lines
description: Balance lines in Style › Text for a heading and a text element: text-wrap balance on the element's class per screen size, off as wrap above a size that balances, the hint, where it is not shown
---

## Where is it?
- Style tab, Text section: the switch "Balance lines" right under Line Height, with the hint "Browsers that do not know it keep the usual wrap." under it (`_sdBalRowHtml()`).
- Shown for one heading or text element (`_sdOptIsText()`: semantic h1–h6, p, span; content heading, paragraph) whose custom style is on (`_sdStateNode()`). Not for several elements, a system widget's or a shared component's element.

## What does it write?
- `text-wrap: balance` on the element's custom style class, at the screen size chosen in the Text section's size chooser (`_sdSpSize`), like Font Size by size: XS is the base rule, a larger size an `@media (min-width: …)` rule (`designer-size-per-screen.md`). `PGSizeStyle.balanceWrite()` in `pg_size_style.js` (part `spacing`).
- Off at a size where a smaller size balances writes `text-wrap: wrap` there; off where nothing below balances takes the size's value out; on where a smaller size already balances takes the size's own value out.
- One undo step through `_sdStateWrite()`; the element gets a custom style class the first time. Nothing is a class or an inline style.

## How is it read?
- `PGSizeStyle.balanceOn()` at the chosen size. Nothing is parsed or loaded while User Styles hold no `text-wrap` for the element's class; one that does loads the part `spacing` and draws the panel again. The switch's tip names the size ("From LG up") above XS.

## What is left out?
- No changed dot and no line in "Only what I changed". Under a state the Text section is closed, "same in every state".

## Where is it tested?
- `tests/designer_size_style_test.php` (`test_designer_size_style_balance_lines`); the switch was driven in a sandbox.

Related: docs/memory/designer/designer-size-per-screen.md, docs/memory/designer/custom-style.md
