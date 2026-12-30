---
name: settings-assistants-permissions
description: Site Settings › Assistants and agents, the row "Permissions": a line an assistant with seven area tiles (Off, Reads, Proposes, Does without asking), what each level is read from, the legend
---

## What does the row "Permissions" show?
- A line an assistant, in the list's order: picture, name, @name, a tile for each of the seven areas of Application Access, and a count such as "31 permissions · 2 jobs without asking" ("No permission yet" for none). Five lines, then "Show all N" (`pgset-ws-permissions-all`); the Site keeper stands last, also after the fifth.
- "Edit" opens the assistant's permission window (`ui/settings-assistants-permission-window.md`); without an application (MCP servers, one not set up) the drawer the list's Edit opens. The keeper's button leads to its screen.
- All seven tiles are always drawn (Application Access leaves out an area whose module is off): the rows are compared column by column.
- Under the lines: one legend, who may use the assistants, the line on bulk deletes (it stood under all the rows before), and that a missing permission is asked under the assistant's answer.

## Where does each level come from?
- `ws_assistants_permissions_reach()` (`includes/workspace/assistants_permissions.php`, pure) over `api_app_reach()`: Off without a scope, Reads with reading scopes, Proposes where the application writes, since an assistant's change waits on a card.
- Does without asking: a standing permission of the whole site (`workspace/assistant-standing-leave.md`) that holds now and whose kind the application may write. A person's own or a channel's is not in the tile.
- An application that is switched off, run out or deleted leaves every tile Off; the first two say so in the line under the tiles. An MCP server has no application: Off, with its own line.
- A key that also works when nobody asks (`ws_claude_key_state()` is `before`, or an agent not on "Works only on what it is asked") changes things at once there: a line under the tiles says it, the tiles stay on Proposes.

## And the Site keeper's?
- `ws_assistants_permissions_duties()` (pure): the highest level of its allowed duties in each area; `ws_assistants_permissions_duty_rows()` names the permission row of each area of `ws_assist_area_rows()`, and a test fails for a new area without one.
- "Does" counts only while the keeper acts alone and no trial week runs, else it is Proposes. Drawn for whoever may open the keeper, once a permission was given.

## How is it drawn?
- The tiles are one picture (`role="img"`) named with every area's level, with a tooltip a tile; no button and no popover.
- `.pg-area-tile.is-outline` is Reads, `.is-write` Proposes, `.is-write.has-money` (the dot) Does without asking. Application Access keeps its light blue for Reads. The sample is in "Area tiles" on Design examples.

## What does it read?
- All the applications in one query, the standing permissions in one: the number of queries does not grow with the agents (measured 145 before and 153 with the row, the same with 6 and 40 agents; 98 KB more HTML with 40 for "Show all").

Test: `tests/settings_assistants_permissions_test.php`.

Related: docs/memory/ui/settings-assistants-list.md, docs/memory/api/application-access-list-tiles.md, docs/memory/workspace/assistant-standing-leave.md
