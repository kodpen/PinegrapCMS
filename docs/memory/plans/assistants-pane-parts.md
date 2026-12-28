---
name: assistants-pane-parts
description: Plan assistants-pane, the map: every part the pane Assistants and agents has today, by its row and English label, with its new place: stays, moves or goes
---

## Which rows move whole?
- Nothing inside them changes; a key is its card's id without `pgset-` (`ws_assistants_fold_order()`).
- `ws-content-rules` Content rules: second group, third row.
- `ws-keeper` Site keeper: third group, first row; shown or hidden as `site-keeper-row.md` says, not by this plan.
- `ws-digest` Daily digest: third group, second row; gains one line naming who writes today's digest (`keeper-digest-duty.md`).
- `ws-assist` Assistant jobs in flows: third group, third row; its "Do not touch" value row goes (below).
- `ws-mcp` MCP servers, `ws-voice` Voice, `ws-canvas-templates` Canvas templates: fourth group, in this order.
- `ws-use` Use by person: fifth group, alone.

## Where do the parts of Claude's row go? (`ws-claude`, `ws_claude_row_html()`)
- The row becomes a list row; its parts go to Claude's drawer, opened by "Edit", in this order.
- Notices: the drawer's top, one line each; the list row's pill carries the state.
- The switch with its sentence and "How does this work?": first in the drawer.
- "Application" with its select: a section of the drawer.
- "Routine address and token", its state and "Manage in Connections": the section "Connection".
- The Daily digest cell: goes; the Daily digest row says it once.
- "Try": the drawer's foot and nowhere else. "Set up on claude.ai" / "Finish the set-up": the list row's action while a set-up waits, and the drawer's foot.
- "The latest requests": a quiet link in the foot.
- The fold "Key and secret": last in the drawer, open when it needs something, as today.

## Where do the parts of Pinegrap AI's row go? (`ws-ai`, `ws_ai_row_html()`)
- Notices, the switch with its line and "How does this work?": the drawer's top.
- The facts line (Licence, Model, tokens): under the switch, unchanged.
- "Try the connection": the foot's "Try". "The latest requests" and the last request's line: the foot.
- The fold "Application": a section; its list of scopes goes, and a link "Permissions" opens the permission window.

## Where do the parts of the Agents row go? (`ws-agents`)
- Its help line: the list's one help line. "No agent yet": goes, the list is never empty.
- "Add an assistant" and "Add an agent": one "+ Add"; `pgset-ws-agent-0` stays the Add window's id.
- An agent's row (picture, name, handle, role pill, summary line, the door's warnings, state pill): a list row; the summary follows the kind on the one line, the warnings stay under it.
- "Show all N" (`pgset-ws-agents-all`): over the whole list, those needing something first.
- The agent's drawer `pgset-ws-agent-<id>`: stays as it is, with two changes. A new agent's "Kind" select goes: the chosen card sets it. "Start from an application": the Add window's step "Connection".
- "For its requests alone": goes from the drawer; the permission window holds it as "Works only on what it is asked".

## Where does the row "Changes without asking" go? (`ws-standing`)
- The row goes. Its two switches an assistant (a product's "on sale", an offer's status) are the stop "Without asking" of Store, Products and Store, Offers in the permission window, for the same roles, saved only when moved.
- `pgset-ws-standing` opens the row "Permissions".

## Where does "Do not touch" go?
- The site's list (the value row and its drawer in Assistant jobs in flows, `assist_site_card.php`): the row "Do not touch", second group.
- A flow box's field and the keeper's sub-fold stay where they are; each shows the site's list above its own, read only.
