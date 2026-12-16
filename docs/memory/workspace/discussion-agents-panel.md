---
name: discussion-agents-panel
description: A discussion's drawers: "People in the discussion" only shows; "Edit discussion" holds name, Bring people in, its agents; the menu; the head's faces
---

## What does "People in the discussion" show?
- `view.showPeople()` (workspace.js; the head's faces) only shows: "People here" with its count in a pill, the people, a quiet "Bring people in" button; a line; "Agents here" with its count and, for whoever may change them, a "Manage" link at its right end; the rows Channel info draws (`agentInfoRow()`, `channelAgents()`). No foot.
- "Bring people in" shows when the viewer may post, the discussion is open and somebody who reads the channel is not in it (`discussionOutside()`); it and "Manage" close the drawer and open "Edit discussion" at their part.
- The agent rows: Claude and Pinegrap AI where they can be asked; its own agents; the channel's agents asked there by name (`reach_from`); the one it follows, badge "Follows here" (`following`).
- The symptom it fixed first: the panel listed people only (owner, 2026-11-17, message 8422). Then (owner 2026-12-15, message 2389): the agents' settings stood at the foot of a drawer named for people, reached only by "Bring people in"; the picker was squeezed to a strip.

## What does "Edit discussion" hold?
- `view.editDiscussion(at)`, drawer `#ws-thread-edit`, three parts with a line between, each saving by itself, no foot. `discussionEditParts(channel, outside)` (pure, `tests/workspace_discussion_edit_test.php`) says which are drawn.
- Name: the field "Rename" asked in a dialog before (80 characters), a quiet Save dimmed until the text differs, Enter saves; `ws_thread_rename`, the toast "Saved.", the drawer stays open. For whoever may post in an open discussion.
- Bring people in: the label, "Only people who read the channel can take part.", `peoplePicker([], outside)`, a small filled button "Bring in {n} people" ("Bring in 1 person"; "Bring people in" and dimmed while nobody is chosen); `ws_channel_members_add`, then the drawer closes and the discussion is read again. Same condition, and somebody left to bring in.
- Agents in this discussion: `PGWsChannelAgents.mount(…, { discussion: true, reveal, changed })`, unchanged inside; drawn when the channel detail's `agents_can_edit` is true (`ws_channel_agents_can_edit()`: the registry is there and `ws_channel_agent_add_problem()` lets the viewer) and the room has no guest. A change redraws the head's faces.
- `at`: 'people' scrolls to that part and focuses the picker's search (or its first row); 'agents' lets the module scroll to its title once drawn; '' focuses the name.

## What does the menu offer?
- "Edit discussion" (`bi-sliders`) first, when any part would be drawn; "Bring people in" opens it at the people; Conclude and Leave unchanged. "Rename" and its dialog (`view.rename`, `th_rename`, `th_rename_title`) were deleted.

## What do the head's faces show?
- `memberFaces(faces, channel, true)`, as the channel head: the people, the agents' squares (`channelAgents()`), one count of both. Before, with an agent added the owner still read it as his alone (message 2398). `view.redrawFaces()` draws them again after a sync that brings the follow or the agents, and after an agent change.

## Where does the agent list come from?
- `ws_channel_member_agent_rows()` (pure, `channel_agents_panel.php`): own rows first, then the unarchived channel's allowed rows of active agents with no own row (`ws_agent_reach_merge()`).
- `ws_channel_member_agent_list()` reads it for the payload's `agents`, the API and `ws_agent_card()`. Tests: `tests/workspace_discussion_agents_test.php`.

## Who may change what?
- Unchanged by the redraw (`channel-agent-rights.md`): "Add an agent" only with `can_add` (in a private channel's discussion only its manager); "Add all" / "Add the chosen" (`ws_channel_agents_add_many`) as before.

## How does an agent row hold in a narrow column?
- `.ws-info-agents`: the badges move whole to the next line, the role is cut, never the badge (`workflow/look-narrowest-column.md`).
