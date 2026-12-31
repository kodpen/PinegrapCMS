---
name: assistant-standing-leave
description: "Allow for good" on an assistant's change card and the two switches on Settings, Assistants: whose work a standing permission covers, who gives it, when it holds, how it is taken back
module: user_write, assistant_panel_context
---

## Which changes may an assistant be allowed for good?
- Two, one permission each: a product's "on sale" and an offer's status. Putting a product on sale and switching an offer are asked of a person; a person may allow an assistant one of the two for good, and take it back.
- The register is `ws_change_standing_kinds()` (`agent_tiers.php`). `tests/assistant_standing_leave_test.php` walks every kind and field, so a third one is a decision, never a side effect.
- One record changed only: a new record, many records and a step of a chain are asked.
- Owner's decision: `workflow/decisions-made-product-400.md`; the table: `workflow/decisions-made-schema-127.md`.

## Whose permission counts?
- Table `ws_standing_leaves`, one row a permission: a person's (`user_id`), a channel's (`channel_id`), the site's (both 0). The unique key makes two presses one row.
- A person's: their own talks, jobs and flows' jobs with that assistant. Somebody else with the same assistant is asked.
- A channel's: an application working by itself there; a permission lifts no tier.
- The site's: the work of everybody who may make the change themself.
- A run on a task or in a note, and a message an application or a connection wrote, always ask: the request does not say that the person asked.

## When does it hold?
- `ws_standing_holds()` looks when it is used: the giver may still make the change, still manages the channel, still has role 0, 1 or 2 for the site's. The person the assistant works for must be able to make it too.
- Nothing is kept: `ws_change_apply()` reads it again where the change is written, so one taken back meanwhile stops a waiting change.
- What cannot be read is no permission, and the change is asked.
- While a line the person wrote waits unread by the assistant, `ws_standing_run()` applies nothing more: the changes stay on their cards, the permission itself stays.
- It covers its own field only: a change with other fields is judged by those as well (`ws_talk_leave_standing()`).

## How is it given?
- The card's "Allow for good", beside "Allow" (`ws_standing_offer()`): on a change of that field alone, to who may give it; it applies the change first, then writes the row (`ws_standing_allow()`). In a channel a channel manager gives it.
- Site Settings: the stop "Without asking" of the assistant's permission window, for roles 0, 1 and 2 (`ui/settings-assistants-permission-window.md`). The save acts only on a stop that was moved (`ws_standing_site_card_save()`).
- A site's row whose giver may no longer give it is drawn on, "Not in force now": it would hold again with their right, so it is seen and another stop takes it back.
- No API or MCP file writes the table; a test holds the list of the files that do.

## How is it taken back?
- A person's: the assistant window, opened Context row, "What it may do without asking". A channel's: the same list in the agent's settings of Channel settings. The site's: another stop in its window; the other two stay.
- The site's of every assistant on an application goes with it or its write permission, whichever screen writes it (`ws_standing_site_follow()`): the window's Reads and Off. One given again is "Proposes"; "Without asking" is chosen anew.
- It goes with a deleted or erased person, as owner and as giver, and with a removed channel, agent or MCP server (`ws_standing_forget()`).

## What is written down?
- The site log at giving and taking back; the change's decision line names whose permission it was, who gave it and when. Undo stays 7 days.
- A talk draws no decision line, so the change keeps the permission's ids in its `snapshot` (`standing`) and its card says the same (`ws_change_stood_on()`).

Test: `tests/assistant_standing_leave_test.php` (#21619).

Related: sale-flags-ask-a-person.md, assistant-asking-cards.md, agent-risk-tiers.md, channel-agents-panel.md
