---
name: flow-draft-in-assistant
description: Plan (owner 2026-12-24): an assistant asks for a permission it lacks with a card in every assistant window; the Flows gallery card opens the Assistant column; steps FA1-FA5
priority: 7
---

## What is it for?
- Owner (2026-12-24): "asistan ile üret kutusundan input kaldıralım tıklanınca ekranın yanında asistana sor penceresi açılsın, kullanıcıya bilgi verilsin akışınızı tarif edin gibi. gönderince asistan izin ihtiyacı varsa sorsun ve herşey netleşince akış üretsin."
- Owner (2026-12-24): "bu senaryoyu başka alanlarda da yaşamak istemiyorum izne ihtiyacı varsa asistan sorar bu kadar basit. asistan penceresi aslında tek tip sadece kanaldaki direkt mesaj alanı farklı o da ekranı görmesi vs. gereksiz olacağı için ancak asistanın diğer kabiliyetleri genel olarak ortak olmalı"
- Came up when the gallery's card drew a "Write a post" box whose application lacked a permission and nothing asked him: the card's sentence goes to a call without tools (`workspace/workspace-flow-ai-start.md`), and in a talk an assistant only names the permission and the settings row.
- It carries `workflow/decisions-made-product-207.md` to every window: said in place, asked and given, never given automatically.

## What holds for every step?
- An application's rights grow only on a person's yes; no tool gives a permission. A person who lacks the right themself reads the sentence and gets no button.
- A permission is named by its Application Access label. Both assistants: Pinegrap AI with its key, Claude with its application.
- No schema. The card is copied from the Design examples screen; a step that draws opens the screen on a sandbox.
- The "Write a post" box's "Where" field that says why it is empty is bug #19690, a PR of its own.

## Which steps? (claim as `[plan:flow-draft-in-assistant] FA1 — …`)
The plan's holder marks lines `free`; a line without the word waits. What each step holds: `plans/flow-draft-in-assistant-steps.md`.

- FA1 (M) `free` The card "Permission needed" under an answer, its "Give the permission" with a confirm, one giver, the request asked again; one builder for every assistant window.
- FA2 (M) after FA1: every tool's permission stop raises the card, held by a test over the tool register; `propose_flow` asks before it draws.
- FA3 (M) after FA2: the gallery's card without a field opens the Assistant column with a guide; a drafted flow opens on the canvas.
- FA4 (M) after FA1, beside FA2: one list of the assistant windows and the tool groups each offers, held by a test; a missing group is a row with its reason.
- FA5 (S) after all, by the architect: the memory files written, this plan's files deleted.

## What is left out?
- A permission met by a flow's run: a run has nobody to ask, and publishing refuses it as today.
- An MCP server's alias and an app agent.
