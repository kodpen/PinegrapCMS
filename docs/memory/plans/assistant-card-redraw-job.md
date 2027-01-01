---
name: assistant-card-redraw-job
description: Step ASC2 of plans/assistant-card-redraw.md in words: the Assistant card's one writing box, "Sor / İş ver", whom the picker lists, which channel a job goes to, what is said and what is refused
---

## ASC2: how is the box put together? (pins 4, 9-11, 22)
- One form `pg-dash-ai-box`: the field (today's `pg-dash-ai-input`, 4000 characters); under it `pg-dash-ai-box-row` with the switch (`pg-seg`, a radio group "What to do": "Ask", "Give a job"), the picker (the docked column's `pg-assistant-who`, `pg-assistant-pick`, `pg-assistant-pick-list`, with its keyboard and its closing as there) and Send (today's button).
- Today's separate job box (`job`, `no_job`, `pg-dash-ai-job`) goes. The status line stays under the box; the last-conversation line and "Konuşmayı aç" are drawn under "Ask" only.
- "Ask" is chosen when the card is drawn. Under 640 px the picker takes the row's first line.
- A person whose "May use assistants" is off gets no box: the note, as today.
- Picture: `ui/dashboard-v2-ai-card-drawing/card.html`, boards 2, 3 and 5; the sheet wins over this file.

## ASC2: what does "Ask" do?
- What the field does today (`ui/dashboard-v2-ai-card-ask.md`): `assistant_talk_send`, then the docked column opens. Placeholder "Ask the assistant".
- The picker lists whom `pg_assistant_panel_pick()` lists in the column; a choice is `pg_assistant_panel_chosen()`'s, so the card and the column agree.
- Nobody can be asked (only agents work): "Ask" is disabled and "Give a job" is chosen.

## ASC2: whom does "Give a job" list? (pins 15, 16)
- In this order, each with its face, its name and a line under it: Pinegrap AI while on ("ready"); each model assistant of `ws_talk_assistants()` ("model assistant"); each active application agent of `ws_agents_list()` ("agent · in #{channel}"); Claude ("ready", or "not connected": then quiet, `aria-disabled`, never chosen).
- The choice is kept for the person; one that is no longer listed falls to the first that can take a job.

## ASC2: which channel does the job go to? (pin 17)
- `pg_dashboard_v2_ai_job_channel()` is told whom: the channel the person last asked that one in, else the oldest public one; only an unarchived channel where they may post and that one may be asked (`ws_ai_channel_allowed()`, `ws_claude_channel_allowed()`, `ws_model_channel_allowed()`; for an agent an allowed row of `ws_channel_agents()`).
- The note under the box names it: "Written to #{channel}; the team reads it too. If it changes a record, it comes for your approval first." Placeholder "What should be done?".
- No such channel: Send is disabled and the note reads "There is no channel where you may ask {name}. Somebody who manages a channel can allow it from the channel menu."

## ASC2: how is it sent, and what is said?
- The card writes nothing itself: `ws_send` to that channel, the one's tag before the text (`ws_ai_tag()`, `ws_claude_tag()`, the `<@app:N>` of a model's or an agent's row), then today's kick: `ws_claude_kick` for Claude, `ws_ai_kick` for Pinegrap AI and a model. An agent wakes by its mention.
- Sent: the field empties; status "Sent to #{channel}. {name} answers there." with "Open it" to the message.
- Refused by the Workspace (no right to post, a channel archived meanwhile, a text too long, a person's limit): the Workspace's own sentence in the status line; the text stays in the field.
- No answer from the server: "That could not be sent. Please try again." An empty text sends nothing.

## ASC2: which tests?
- `tests/dashboard_v2_ai_test.php`, red first: the list and its order; Claude not connected; the channel for each kind and none; a kept choice that fell away; a person switched off.
- The script's pure parts (which mode, which placeholder, what Send posts) under node where they stand apart.

Related: docs/memory/plans/assistant-card-redraw.md, docs/memory/plans/assistant-card-redraw-screens.md, docs/memory/ui/dashboard-v2-ai-card-ask.md
