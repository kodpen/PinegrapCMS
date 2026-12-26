---
name: assistant-windows-same-tools
description: Plan (owner 2026-12-24): the tool groups an assistant still lacks in a channel, on a task or note and in the Studio are brought there, so every assistant window can do the same; steps AW1-AW6
priority: 7
---

## What is it for?
- Owner (2026-12-24): "asistan penceresi aslında tek tip sadece kanaldaki direkt mesaj alanı farklı o da ekranı görmesi vs. gereksiz olacağı için ancak asistanın diğer kabiliyetleri genel olarak ortak olmalı".
- After FA4 of `plans/flow-draft-in-assistant.md` the list in `includes/workspace/assistant_windows.php` names three groups as owed: picture, video and document in a channel; the groups on a task and a note; the groups in the Studio. This plan closes those rows.

## What holds for every step?
- No schema. Both assistants. A card is the one the other windows draw (`workspace/assistant-talk-overview.md`), never a second look.
- A press on a card runs as the person who presses: their own right on the record is checked at the press, never the asker's. Whoever may open the place reads the card; who lacks the right reads the sentence and gets no button.
- A missing permission is asked for with the card of FA1 in these windows too.
- The step removes from the windows' list the row it closes, in the same PR, so the test over the list keeps counting what is owed.
- A step that draws opens its window on a sandbox at 1440 and 390 px.

## Which steps? (claim as `[plan:assistant-windows-same-tools] AW1 — …`)
The plan's holder marks lines `free`; a line without the word waits. AW1 waits for #20122 and the other open lines in `ai.php`.

- AW1 (M) A channel: picture, video, document. The file is saved in the channel's own folder (`ws_channels.folder_id`) after the asker's upload right is checked, and the answer says where it lies. "Edit in Artifact Canvas" follows the file's rights; "Draw again" is the asker's. A video the server cannot make is drawn by the asker's open tab, and the card says so to everybody else.
- AW2 (M) after AW1: a task and a note, proposals. `ws_ai_permission_origin()` answers for both windows. A note stays text: what is proposed or made for it stands in the asker's own talk, with a one-line link in the note, because a note is read and printed by people who may not do what a card does.
- AW3 (M) after AW2: a task and a note, what is drawn (canvas, picture, photos, video, document, live page). A task's files go to its own attachments; a note's are the asker's own, shown in their talk with the one link line in the note. Cut in two, the task first, when it passes a step's size.
- AW3b (S) after AW3: a task and a note, a page's content and design. The proposal stands in the asker's talk; the page's own right is checked at the press, and one press never does two things.
- AW4 (M) after AW3b: the Studio, the reading tools and proposals. Added groups come only through `load_tools`: the Studio already sends 32 tools.
- AW5 (M) after AW4: the Studio, canvas, video, document and voice; cut in two when it passes a step's size.
- AW6 (S) after all, by the architect: the memory files written, this plan deleted.

## What is fixed for the Studio?
- A record's card stands in the Studio's talk, never beside the design's Apply: one press never does two things.
- The link buttons stay left out there, as `workspace/assistant-talk-overview.md` says.

## What is left out?
- Seeing the screen in a channel's direct message: the owner left it out by name.
- An MCP server's alias and an app agent, as in the first plan.

Related: docs/memory/plans/flow-draft-in-assistant.md, docs/memory/workflow/decisions-made-product-207.md
