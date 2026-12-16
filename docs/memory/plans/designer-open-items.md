---
name: designer-open-items
description: Plan (owner 2026-12-15): the Page Design Studio's seven open items: states for several elements, background under a state, text balance, Check for issues, component options, Assistant tools
priority: 6
---

## What is it for?
- Owner (2026-12-15, agent channel poll message 2461): "Tasarımcının yedi kalemi plan olsun". The seven are what memory lists as not built: `designer/designer-options-states.md`, `options-panel-census.md` ("What is still left out?"), `designer-assistant-overview.md` ("What was left out?").
- The screens and the rules of each part: `designer-open-items-screens.md`.

## What stays?
- A state's value is written to User Styles on the element's custom style class, one undo step a change (`designer-options-states.md`); nothing becomes a new inline style (`designer-options-new-row.md`).
- No schema. A component's options are keys of the design's own tree; a step that needs a column or a table stops and asks (Working mode 10).
- A new row or window follows the Options panel's and the look's patterns; none is drawn past them.
- After a change in `style_designer.src.js`: `node --check`, the designer's tests, the screen opened on a sandbox.

## Steps (claim as `[plan:designer-open-items] DSO<n> — <topic>`)
DSO1 to DSO3 change the Options panel and go one after another; DSO4, DSO5 and DSO7 touch other screens and may run beside them, one at a time on a file.

- DSO1 (M) States for several elements: the State row in the panel of several elements; a value is written to each element's own class in one undo step; a mixed value reads "— Multiple —".

- DSO2 (M) after DSO1: Custom Background Color and the background layers under a state.

- DSO3 (S) after DSO2: "Balance lines" on a heading and a text.

- DSO4 (M) The "Check for issues" window over the whole design, first part: the window, the groups it gathers from the checks that exist (Audit, broken links, the Publish check, the SEO score), a jump to each finding.

- DSO5 (M) after DSO4: its two new checks: classes used but defined nowhere, and inline styles that can move into a class, with "Move into a class" on a finding.

- DSO6 (M) after DSO3: component options, the model: a designer defines on a shared component up to twelve options (a switch or a list of choices), each setting a class or an attribute on an element inside; kept in the component's tree; drawn on every use; pure functions with tests red first.

- DSO7 (M) after DSO6: component options on screen: "Options" in the component's edit mode, and the rows a use of the component shows in Content.

- DSO8a (M) after DSO7: the Assistant's first tool: a list bound to a collection from a sentence ("Bind this list to …"), as a proposal the person applies, never written by itself.

- DSO8b (M) after DSO8a: its second tool: a design's repeated values moved to design variables, as a proposal too. The two share the Assistant's files, so they go one after the other.

- DSO9 (S) after all: Close-out, by the architect: the three "left out" lists corrected, this plan's files deleted.

## Open questions (asked when the step is claimed)
- None.
