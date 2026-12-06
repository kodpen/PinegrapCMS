---
name: design-variables-keys-reset-paste
description: A design's variables: the key of a new own variable, what "Back to the look and palette" keeps, and a paste or drop of bound elements into a design without a variables file (PR #13126)
module: design_variables
---

## Which key does a new own colour or size take?
- `_sdVarsNewKey()` (part `variables`): `colour-<n>` / `size-<n>`, counted on from the rows there, never a row's key and never the token of a removed one that elements still read. Before PR #13126 such elements took the new value without a word.

## What does "Back to the look and palette" keep?
- The four groups go back to the defaults; the own variables and the page transition stay (`_sdVarsResetModel()`). Before PR #13126 the transition, kept in the same model, was dropped and the next Save wrote the file without it.

## What does a paste or a drop of bound elements do?
- In a design with no variables stylesheet (none saved, none tried on), elements that read a built-in variable give the design its variables as a binding does: model into `style_variables`, stylesheet tried on, Save writes the file (`_sdVarsEnsure()`, `_sdVarsNeedSheet()`, part method `ensure`). Before, a copy from another design or site showed no value.
- An own variable (`c-…`) of another design alone asks for nothing: the defaults do not define it, so such an element still shows no value.

Related: docs/memory/designer/design-variables-tab.md, docs/memory/designer/design-variables-options.md
