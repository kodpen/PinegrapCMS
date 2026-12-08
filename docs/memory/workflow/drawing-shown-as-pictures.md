---
name: drawing-shown-as-pictures
description: A drawing is shown to the owner in the agent channel as picture files, today and new each its own picture in one message, never as a live page with a switch (owner, 2026-12-08)
---

## What did the owner say?
- Owner (2026-12-08, agent channel message 1084), under a drawing sent as a live page with a "today / new" switch: "gelecek çizimleri görsel olarak gönder çünkü eski yeni arasında geçiş düğmesi çalışmıyor bunda".
- He reads the channel on a phone. There the switch did nothing, the page did not scroll smoothly and Full screen made it narrower (issue #14264).

## How is a drawing shown in the channel?
- As picture files: the screen as it is today and the new screen each its own picture, a third for the dark theme when the rules read differently there.
- All of one drawing in one message: `POST /workspace/channels/{id}/files` as a form part, the first file with `text`, `parent_id` and `follow` (how many come after), each next one with `group` (the first file's message id) and `follow` counting down to 0 (`workspace/workspace-file-groups-agents.md`).
- Each picture carries its own name in a band at its top ("Bugün", "Yeni", "Yeni, koyu tema") and one line saying what it shows, so a picture opened alone still tells which state it is.
- A phone screen is shot at its own width (360 px) with a device scale of 2, a wide screen at the width `drawing-is-real.md` asks for.
- The question that goes with it names the pictures by `<#message:ID>`.

## What does not change?
- What a drawing is made of and where it is kept: `drawing-is-real.md`. The folder in the repo still holds the `.html` sheet with every part told; the channel gets its pictures.
- A live page stays for what people use rather than look at (`workspace/agent-page.md`); it is not the way to show two states of a screen.

Related: docs/memory/workflow/drawing-is-real.md, docs/memory/workspace/workspace-file-groups-agents.md, docs/memory/workspace/agent-page.md
