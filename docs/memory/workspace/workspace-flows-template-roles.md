---
name: workspace-flows-template-roles
description: The flow template setting "Which column is which" (type roles): a role to a column of the chosen table or to a choice of its status column; how a template uses it, its checks, the panel
---

## How does a template ask which column is which?
- The template gives `roles`: role => `label` with `types` (the column types it takes), or with `of` (the status role it is a choice of). It asks a `table` too, listed before the roles.
- A box's setting has a third part, the text of the field with `{{role.<role>}}` where the answer goes: `array('roles', 'cells', '{"{{role.status}}":"{{role.drafted}}"}')`; a list of texts for a field that is a list (For each's `fields`). The box's own config stays without a mark, so nothing shows after "Close".
- In a box after For each the topic's value is `{{node.each.cell_{{role.topic}}}}`. Column ids are digits and choice keys `[a-z0-9_-]`, so both are safe in a box's JSON.
- No schema: the answers go into the boxes and are kept nowhere else. A template saved from such a flow asks its table, not the roles.

## What is checked, and where?
- `ws_flow_template_roles_check()` (answers): every role has an answer, none twice; the sentence names the role.
- `ws_flow_template_roles_refusal()` (the table as it stands): no column of the type, a column gone or of another type, a choice gone. Asked by the setup panel and by POST /workspace/flows.
- `ws_flow_template_roles_tables()`: the person's tables that can carry the roles, given with the template as `tables`; the panel lists only these. None: dimmed with the code `roles` and the columns to make.

## What does the panel do? (workspace_flow.js)
- `setupRoles()` draws a list per role; `rolesAt()` fills them: a role not answered yet by its label, or the only column of its type when no other role wants it.
- Another table keeps a role whose column is there (same id, or same name and a right type) and leaves the rest empty, to be asked; going back brings the first answers. The choices follow the status column.

Tests: `tests/workspace_flow_template_roles_test.php`.

Related: docs/memory/workspace/workspace-flows-template-complex.md, docs/memory/workspace/workspace-flows-template-setup.md
