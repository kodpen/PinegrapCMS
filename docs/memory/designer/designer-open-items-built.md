---
name: designer-open-items-built
description: The Page Design Studio's seven open items as built (2026-12-15 to 17): State row for several elements, layers under a state, Balance lines, Check for issues, component options, two Assistant tools
---

## What were the seven items?
- Owner (2026-12-15, agent channel poll message 2461): "Tasarımcının yedi kalemi plan olsun", the designer's seven open items made one plan. They were what memory listed as not built: the State row's (`designer-options-states.md`), the census's (`options-panel-census.md`) and the Assistant's (`designer-assistant-overview.md`) "left out" lines.
- All landed by 2026-12-17. The bug hunt over them: `designer-open-items-hunt.md` (#15895).

## Which file holds each?
- The State row for several elements, "— Multiple —" (#15607): `designer-options-states-several.md`.
- Background layers under Hover, Focus or Pressed (#15638): `designer-options-states-bg-layers.md`. Custom Background Color gave way to that list in #11737; an old custom colour reads as a colour layer (`designer-options-bg-layers.md`).
- "Balance lines" in Style › Text (#15652): `designer-options-balance-lines.md`.
- The "Check for issues" window beside Publish (#15612): `designer-check-for-issues.md`; its Classes and Inline styles (#15659): `designer-check-for-issues-own.md`, `designer-check-for-issues-inline-move.md`.
- A shared component's "Options" and a place's choices (#15679, #15698): `component-options-model.md`, `component-options-screen.md`.
- The Assistant's "Bind this list to …" (#15724): `assistant-bind-list.md`; "Move values to variables" (#15764): `assistant-move-to-variables.md`.

## What does every one keep?
- A state's or a screen size's value goes to the element's own custom style class in User Styles, one undo step a change; nothing becomes a new inline style (`designer-options-new-row.md`).
- No schema: a component's options and a place's choices are keys of the design's own tree.
- Check for issues reads the checks that exist; none is run twice or reworded.
- An Assistant tool answers with a proposal a person applies, in the Studio only; nothing is written by itself.

## What did they leave out?
- With several elements selected, the state rows of Transition, Transform, the effects and the text are not drawn, nor the states' lines in "Only what I changed" (`designer-options-states-several.md`). Under a state a lone picture has the plain Position row (`designer-options-states-bg-layers.md`).
- Balance lines has no changed dot and no line in "Only what I changed".
- bind_list takes no filter by a dynamic value (`assistant-bind-list.md`). Undo of a move_to_variables Apply puts back no built-in variable's value it set; the own variables it made are taken out since #16076 (`assistant-move-to-variables.md`).
- A deleted component option's stored choice leaves a place when that place next picks a value, not at every save; drawing ignores it meanwhile (`component-options-screen.md`).

Related: docs/memory/designer/options-panel-census.md, docs/memory/designer/designer-options-states.md, docs/memory/designer/designer-assistant-overview.md
