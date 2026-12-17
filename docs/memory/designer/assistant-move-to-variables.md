---
name: assistant-move-to-variables
description: "Move values to variables" in the Studio's Assistant (#15764): the move_to_variables operation, which values it reads, the card's checkboxes, how the Studio writes variables and places at Apply
module: designer_ai_vars, agent_guide_designer_vars
---

## What does move_to_variables do?
- `{"op":"move_to_variables","values":[{"value":"#1a73e8","variable":"brand"},{"value":"18px","name":"Card text"}]}` (`pg_design_ai_vars_op()`, pure). The tree is left as it is: it answers `moved` (the card) and `place` `{kind: 'variables', values: [{kind, value, variable, name, custom, places: [{node, prop, was}]}]}`.
- It reads the inline styles of the page's own elements, not inside a widget, shared component, loop area or region: `color`, `background-color`, `border-color` (colour), `font-size` (size), `font-family` (font) (`pg_design_ai_repeated_values()`). A colour is compared as lower-case hex, a size in px or rem; a var(), keyword or calc() is not read.
- One page a proposal (a Whole design request makes one a page). Only a value used twice or more moves. Empty `values` is refused with the list of repeated values, which is how an assistant finds them.
- `variable`: a built-in one takes the value (a colour any of the eight colours, its light value only; a font `font_heading` or `font_body`; a size only `size_base`, within its bounds). `name`: a new own colour or size; its key is the name made a slug of 24 characters. A font is never an own variable.
- Refused: a value given twice, the same variable twice, both or neither of variable and name, more than 24 values, a proposal for a shared component.

## What does the card show?
- `pg_design_ai_vars_present()` in `places`: "Colour #1a73e8, used 3 times" with "Becomes: Brand" or "Becomes: A new variable “Card text”". Each line carries `pick` (its order among all the proposal's values) and `drawDetails()` (`designer_ai.js`) draws a checkbox in the bullet's place while the card waits, checked by default.
- A cleared checkbox is kept in `state.unpicked[proposal id]` and handed to `aiBridge().place(list, skip)`.

## How is it applied?
- Only in the Studio: Apply all, the Workspace and the API say "This change moves values to design variables: open the page in the Page Design Studio and apply it there." (`pg_design_ai_place_in_studio()`).
- `_sdVarsMoveAll()` (`style_designer.src.js`) sends the picked rows to the part `variables`, method `adopt`: one change of the model (built-in value set, or an own row pushed with a free key), which gives a design without variables its stylesheet and Save writes the file. Then each place whose property still holds the value as handed over reads `var(--pg-var-<token>)` (`_sdVarsMoveStyle()`, pure).
- One undo step (#16076; before, each apply/undo left an unused variable, #16056). `adopt` answers `{tokens, made}`; the Apply's undo step keeps `varStep` (the own keys made). Undo removes those still in the model that nothing reads (`_sdVarsUndoPick()`, part method `forget`); one the design had before, or one in use since, stays. Redo puts them back with the same keys and names (`bring`). A built-in value set is not put back.
- A History Load (a revision, a snapshot without its own variables) steps back over the Applies still in the tab's history the same way; Undo of the Load brings them back (`_sdVarsLoadStep()`).
- A value that could not move (a 25th own variable, a design without themes or Bootstrap) counts in "A part the proposal places could not be built here".

## Where else is it?
- Pinegrap AI: tool `move_to_variables`; work list line "Moved values to variables". Start row "Move to variables" (`STARTS`; the longer label was cut off in the two-column start).
- Guide: sub-topic `designer/move-to-variables` (`includes/fn/agent_guide_designer_vars.php`), listed in `pg_agent_guide_designer_tool_subtopics()` so the designer topic stays under its size (`assistant-bind-list-apply.md`).
- Tests: `tests/designer_ai_vars_test.php`; the undo rule in `tests/design_variables_tab_test.php`.

Related: docs/memory/designer/assistant-bind-list.md, docs/memory/designer/design-variables-options.md, docs/memory/designer/designer-assistant-overview.md
