---
name: agent-question-stack-phone
description: Plan agent-question-stack: the folded line, the phone's line and sheet (never over the message box), the height rule, "Waiting for you" on the stack and the bar's chip, the owner's words
---

## What did the owner say? (2026-12-24, on the drawing)
- Owner: "mobilde mesaj kutusu üzerine binerse ajan sorusu seçmeden önce mesaj yazmak isteyen engellenir. en kötü collapse edilmişken mesaj yazma alanı üst kısmında durmalı".
- Owner: "birde ajan sorusu mesaja sabitlenince sizi bekliyor anlamı bir miktar azalıyor onda da güncelleme yapalım dahil et" (with a picture of the open items line and its amber "Sizi bekliyor" pill).
- Owner, on the answered lines: "yanıtlanmış sorunun sağında ok ile soru ve yanıtı genişletilebilsin (tekrar cevaplama yok) bu sayede yanıtım neydi acaba derdi biter" (how: `plans/agent-question-stack-screen.md`, "What happens on an answer?").

## How does it fold?
- The fold button leaves one line in the stack's own row above the message box, never over it: the amber tile, "Agent questions", the amber pill "6 questions wait for you", chevron up; no layer. A press opens it. Kept for the channel in `sessionStorage`.
- The height rule (architect): the open card is at most half the pane high and never leaves the conversation under 160 px; its option rows scroll. Where even the head and one row cannot stand within that (a pane under about 480 px), the stack starts folded.

## The phone (under 576 px)?
- A question never opens by itself. That line always stands in a row of its own above the message box row, so a message is written without opening a question; it is hidden with the keyboard up (`body.ws-keyboard`).
- A press opens the card as a sheet from the bottom over a dimmed page, 8 px clear of the screen's edges so its layers show. Its head keeps the amber tile and the pill and drops the words "Agent question" (the head is too narrow for both beside the pager).
- The fold button, a press on the dimmed page, Escape or Back closes the sheet to the line. Nothing folded lies over the message box: the sheet has no folded form of its own. After the last answer the sheet closes and the line is gone.

## How does the stack say "Waiting for you"? (architect's reading of the owner's second sentence)
- Amber is what waits for the reader, as on the bar's "Waiting for you" chip (`plans/agent-question-stack-top-bar.md`): the stack's tile is amber, the open card's head carries the "Waiting for you" pill after "Agent question", the folded line the pill with the count.
- The chip and its part of the panel no longer list agent questions: the people they listed them for are the people who get the stack, and the stack is their one place. The chip keeps polls, approvals and the check-in, and its count leaves the questions out. `ws_channel_open_items()` and the API's `open_items` are not changed: the chip leaves the kind `question` out where the stack is drawn (AQS2 on a wide screen, AQS3 on the phone).
- A discussion's question waits in its channel's stack, so the channel's chip loses nothing by it.

## Which steps carry it?
- AQS2: the amber tile and pill, the folded line, the height rule, the chip without questions on a wide screen. AQS3: the phone's line and sheet, the chip without questions on the phone. Screen check of AQS3 at 390 px: the line above the message box with the keyboard down, a message typed without opening a question, the sheet closed three ways.

Related: docs/memory/plans/agent-question-stack.md, docs/memory/plans/agent-question-stack-screen.md, docs/memory/workspace/channel-open-items-line.md, docs/memory/plans/agent-question-stack-pictures.md
