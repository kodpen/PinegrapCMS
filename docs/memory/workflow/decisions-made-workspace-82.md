---
name: decisions-made-workspace-82
description: Decisions made, workspace part 82 (2026-12-19): a channel's open items line shows an agent question only to the people it asks
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-workspace-81.md`.

## Who sees an agent question on a channel's open items line? (owner, 2026-12-19, agent channel message 3764)
- Before: the line at the top of a channel listed every open agent question to everybody who reads the channel; the people asked got the "Waiting for you" pill on top (`workspace/channel-open-items-line.md`, his decision of 2026-11-15 in `decisions-made-workspace-34.md`). A member who was not asked saw another person's question there as a notice.
- Owner: "ajan sorusu birisine sorulmışsa diğer kişi içinde sizi bekleyen soru var bildirimi gözüküyor kanalın üst kısmında. bunu sorulan kişi-kişilere çıkacak şekilde düzenleyelim." Quoted in message 3765.
- So: the line, its counted list and `open_items` of `GET /workspace/channels/{id}` carry an agent question only for the people it asks: those it mentions, else the channel's owners (`workspace/agent-questions.md`). Nobody else gets the item. The question's message stays readable in the conversation by everyone who reads the channel.
- Unchanged: a poll and a check-in are asked of everybody and show to everybody. An approval request still shows to everybody, with the pill for its approvers: his words name the agent question, and message 3765 told him so.
- The architect's, not his: the place of the rule (`ws_channel_open_items()`, one list for the screen and the API) and the tests. No schema.
- Not in the code on 2026-12-19; given out as one fix. Its PR corrects `workspace/channel-open-items-line.md` and removes this line.

Related: docs/memory/workflow/decisions-made.md, docs/memory/workflow/decisions-made-workspace-34.md, docs/memory/workspace/channel-open-items-line.md, docs/memory/workspace/agent-questions.md
