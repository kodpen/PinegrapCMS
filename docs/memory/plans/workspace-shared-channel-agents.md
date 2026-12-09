---
name: workspace-shared-channel-agents
description: Plan (owner 2026-12-09): in a channel shared with a guest a team member asks every agent and assistant the channel allows and the @ list offers them; a guest still asks none; one step, SG1
---

## What is asked?
- Owner (2026-12-09, `workflow/decisions-made-workspace-67.md`): "hepsi anılabilir olsun bence, misafir anamasın yeterli."
- Today, while `ws_channel_share_open()` holds, `ws_channel_brief()` empties `claude`, `ai`, `apps` and `approval_agents`, so the @ list finds no agent; `ws_mentions_typed_channel()` takes no agent handle; `ws_claude_channel_allowed()`, `ws_ai_channel_allowed()` and `ws_model_channel_verdict()` refuse.
- A registry application agent still wakes there on a handle typed by hand (`agent_queue.php` has no share test): the list finds nothing for an agent the message wakes.

## SG1 (S): a shared channel asks as an unshared one
- The share no longer closes: the four fields of `ws_channel_brief()` (`includes/workspace/channels.php`), the agent handles of `ws_mentions_typed_channel()` (`refs.php`), `ws_claude_channel_allowed()` (`claude.php`), `ws_ai_channel_allowed()` (`ai.php`), `ws_model_channel_verdict()` with its `$guest_reads` (`model_agents.php`), `ws_approval_agents_offered_in()` (`approval_agents.php`), `ws_message_seen_agents_of()` (`message_seen_agents.php`).
- Each keeps its other tests: the channel's own switches (`claude_access`, `ai_access`), the agent's row, a discussion following its channel. A guest's own room (kind `guest`) stays closed in every one.
- Claude's key reads follow `ws_claude_channel_allowed()` (`workspace/workspace-claude-key-reads.md`): a shared channel is read where Claude may be asked.
- A guest asks nobody, as before: a guest's line, vote, tick, reaction or answer makes no request, whatever it tags. A handle a guest types is not turned into a tag. Where only the channel's refusal kept a guest's tag from asking (the request makers of Claude, Pinegrap AI and a model agent were never reached there), the step adds the sender's test. The guest page's box offers no agent.
- The asked assistant reads a guest's lines as data from outside the team: every brief carries the caution and marks them (`workspace/workspace-outside-caution.md`). Its answer is a line of the channel, so the guest reads it.
- Unchanged: voice messages (`ws_voice_channel_allowed()`, `ws_voice_channel_switchable()`), `shared` in the API's channel settings, the notice of a shared channel.
- Tests, red first: in a shared channel a team member's tag asks an application agent, a model agent, Claude and Pinegrap AI; the brief lists them; a typed handle becomes the tag; approval offers them. There a guest's line with the same tags asks none of the four. A guest's room still refuses each. The tests that hold today's refusal are turned, not deleted.
- Screen check on a sandbox, wide and at 360 px: a channel shared by a link; a team member's @ list with the agents, one asked and answering; the guest page with the answer read and no agent offered.

## What does the step keep?
- Memory it corrects: `workflow/agent-channel-guests.md` and `workspace/model-assistant-channel-rule.md` (no assistant asked while a share is open), `workspace/workspace-typed-mention.md` (no agent handle taken), `workspace/workspace-claude-key-reads.md`, `workspace/workspace-message-seen-by.md` (none in a shared channel); the comments above the functions. It deletes this plan. No `[NEW]` line.
- SG1 (S) A shared channel asks as an unshared one. Claim as `[plan:workspace-shared-channel-agents] SG1 — <topic>`.
