---
name: agent-page-words
description: Plan (owner 2026-12-02): an AI agent changes a page's words without clicking the canvas: the guide names Find and Replace, one operation replaces words in a proposal; steps PW1-PW3
priority: 6
---

## What is asked?
- Owner (2026-12-02, agent channel message 302): an agent editing pinegrap.com in a browser could not change a sentence on the long home page by clicking the canvas, and proposed Replace in the editor's Find and a "change this text" tool. Owner: "yazılımda bu konuda sorun varsa geliştirelim".

## What is there already?
- The editor's Ctrl+F is Find and Replace (`designer/designer-find-replace-scopes.md`); the panel's Find and Replace screen reads Designer Pages and Shared Components (`designer/tree-search.md`). Checked on dev from the keyboard (2026-12-02): Find, Tab, Replace, Count, Replace All changed the sentence; Undo took it back.
- pinegrap.com runs 2026.4.10: its bar button read "Find", the window behind it already replaced, the agent never opened it; the guide for agents is 2026.11.0, so it had none.
- Over MCP: `design.pages.get`, then `design.proposals.create` with `update {node, text}` and a dry run; a designer applies it.
- Neither is missing. Missing: the guide's panel topic names only the Assistant box and the two tools; a sentence costs an agent the page read, the node and the element's whole text; it cannot finish the change itself.

## Which steps?
- PW1 (S) The guide tells a browser agent how words are changed.

- PW2 (M) The operation `replace_text` in a proposal.

- PW3 (S) An agent applies its own words-only proposal. Waits for the owner (poll 20).

## What does PW1 change?
- `includes/fn/agent_guide_panel.php`, section `designer`: words are changed with Ctrl+F (Find and Replace: This page, All pages) and over the site on the Find and Replace screen; type only once the window shows; Escape in a text being edited on the canvas takes the edit back; never click the canvas by coordinates. `tests/agent_guide_panel_test.php`; `api/agent-guide-panel.md`.

## What does PW2 change?
- `pg_design_ai_op_names()` and `_pg_dai_op()` (`includes/designer_ai.php`): `replace_text {find, replace, node, match_case, whole_word}`; `node` narrows it to one element; exact letters unless `match_case` is false. Read and written as the Find and Replace screens do (`includes/fn/tree_search.php`): only the words between tags, never the inside of a `<pg-keep>` part, a bound text, a class or an address. No regular expression.
- No match: 422 `design_text_not_found`, field `ops[N]`, with its hint (`pg_agent_guide_hints()`, `api_error_catalogue()`). The dry run's `steps` name each element changed with its words before and after, cut at 200 characters.
- The built-in assistant gets it through the shared lines (`pg_design_ai_ops_guide()`): the designer topic stays under 4,096 bytes (4,046 today: a line is shortened) and the prompt's hash in `tests/agent_guide_designer_test.php` is updated on purpose.
- Tests: the operation (one match, several, none, inside a kept part, with `node`) and the route's refusal. Memory: `api/agent-guide-hints.md`, `api/agent-guide-designer.md`.

## What does PW3 change, on the owner's yes?
- `POST /design/proposals/{id}/apply` (`design:write`, dry run): only a pending proposal the calling application made, whose operations are all `replace_text` or `update` with `text` alone. Through `pg_design_ai_apply_to_page()` in the owner's name, so it can be taken back; 409 `page_open_in_editor` while somebody holds the page; an activity line naming the application. Any other stays for a designer.

## What waits for the owner?
- Poll 20 (2026-12-02): may a connected agent apply a change of words itself? PW3 starts on a yes and is struck on a no; PW1 and PW2 do not wait.

## What is not built?
- Replace in the code view's search bar (`designer/code-view-tab-search.md` says why); a tool that writes a page's layout without a person.

## Close-out
- The architect deletes this file once the steps have landed and checks `api/agent-guide-overview.md` against them.
