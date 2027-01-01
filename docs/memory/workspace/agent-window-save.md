---
name: agent-window-save
description: Site Settings › Assistants and agents, an agent changed in its drawer and saved by the settings window's Save: which are written, two people on one agent, a new one started
---

## Which agents does a save of the settings window write?
- The one whose own "Save" was pressed, and every other one something was changed in, also after its drawer was shut with its X (#23896). Before, those were dropped while the window said "Site Settings were saved".
- `includes/workspace/agent_window_save.php`: `ws_agent_window_check()` checks all of them through `ws_agents_settings_check()` before anything is written; the save module writes each through `ws_agents_settings_write()`. One refused agent stops the whole save, its drawer opens with the sentence on the field.
- One nobody touched is not written: a write can set its next wake, knock on its door and clear its door's error. An agent whose Delete is pressed is not written either.
- Two agents of one save given the same handle or application are refused (`ws_agent_window_double()`): each was checked against the stored ones alone.

## How is "changed" known?
- Each form an administrator sees carries `ws_agent_was[<id>]`: a short hash of every field as drawn, the secrets by their cipher. `ws_agent_window_drawn()` must give what `ws_agents_settings_form()` draws: a new field goes into both. `tests/settings_agent_window_save_test.php` compares the drawn form with the mark.
- A form without a mark (a page left open over the update) saves by its own button only, as before.

## What when somebody else changed the agent meanwhile?
- Field by field (`ws_agent_window_merge()`): what was changed here is taken as typed, the rest as stored now. The same field changed by both is refused: "Somebody else changed this agent after the page was opened. …"; the typed text stays.
- A door (kind, address, token) and a model (service, address, key, model) are one unit each: a token typed for an address the other replaced is refused.
- Both changed it to the same value: no clash. The drawer's own "Save" follows the same rule.

## What of a new agent that was started?
- The Add window ("+ Add") shut with its X keeps the text, and the window's "Save" then adds the agent as "Add and try" does, or refuses it in the same words. A kind chosen and nothing written adds nothing.
- "Cancel" in that window empties the form (`data-ws-add-cancel`, `model_setup.php`), so nothing is added.

## Which part is the panel script's?
- `pgSettingsKeepOthers()` (the dialog reads the pane again before it posts) leaves the mark of a record, `x_was[7]`, as it was drawn while any `x[7][…]` was changed here; else the fresh mark would hide the other person's change.
- `pgSettingsRestore()` (a settings page drawn again after a refusal) puts a hidden field back only when it has `data-pg-mark`.
