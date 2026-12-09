---
name: bug-hunt-areas-workspace-shared-channel-agents
description: Bug hunt of the agents in a Workspace channel shared with a guest (2026-12-09, after SG1 #14683): the API switch fault fixed, what read clean, what was left and why
---

## Which area did this hunt read?
- What SG1 (#14683) changed: `agent_queue.php` (`ws_agent_after_send()`, `ws_agent_reach_rows()`), `approval_agents.php`, `model_agents.php`, `message_seen_agents.php`, `claude.php`, `ai.php` (`ws_message_by_guest()`, the channel rules), the shared-channel parts of `channels.php` (`ws_channel_detail()`) and `refs.php` (`ws_mentions_typed_channel()`), and every other caller of `ws_channel_share_open()` (2026-12-09).

## What did it fix?
- The external API still took the assistants' switches away in a channel shared with a guest: the channel object gave `claude_allowed` and `ai_allowed` null and `POST /workspace/channels/{id}/switches` answered 422 "This channel does not offer that switch.", while the channel menu offers both there since SG1.
- `ws_api_channel_settings_states()` now passes `guest` (a guest's own room) in place of `shared`; a discussion and a guest's room still carry null. `tests/workspace_api_channel_fields_test.php`.

## What read clean?
- A guest's line asks nobody: Claude and Pinegrap AI test `ws_message_by_guest()` before any request or system line; `ws_agent_after_send()` tests the chain's first entry, which is the message itself (`ws_agent_chain()`); the guest's doors call no request maker.
- A guest's own room and a discussion of one: Claude, Pinegrap AI and model assistants refuse through their channel rules (a discussion follows its channel); "Ask for approval" offers none (`ws_approval_agents_offered_in()`); the seen-by list is empty.
- Briefs name a guest's line "(guest, outside the team)" and the API marks it `outside`; voice transcripts stay off in a shared channel (`ws_voice_channel_allowed()`), as decided.

## What is still open?
- An application or model agent added over the API or a crafted panel action to a guest's own room (the drawer hides it there; `ws_channel_agent_add_problem()` does not refuse the kind) still has its row read by `ws_agent_reach_rows()`, so a team member's message there wakes an application agent. The decision closes the room to "the assistants"; whether that holds application agents too is not written, and the guest page lists registry agents' lines in a guest's room, so it was left.
- No brief tells an asked agent or assistant that a guest reads the shared channel, so an answer may quote what the guest should not read. The decision accepts that the guest reads the answers (`decisions-made-workspace-67.md`); a brief line would be new behaviour, not a fault.

Related: docs/memory/workflow/agent-channel-guests.md, docs/memory/workflow/decisions-made-workspace-67.md, docs/memory/workflow/bug-hunt.md
