---
name: decisions-made-workspace-94
description: Decisions made, workspace part 94 (2026-12-24): a channel's rows under its head become one bar of tabs and chips with one panel and a news pill; one plan with the question stack, priority 8
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-workspace-93.md`.

## How does a channel show what is above its conversation? (owner, 2026-12-24, to the architect)
- Before: under the head stood up to four rows, each in its own form: the share row while a link is open, the catch-up line, the pinned line and the open items line. With the question stack drawn in, a pane 700 px high left the conversation 12 px.
- He asked for the whole channel drawn with a visitor reading it, the tabs, a pinned message and the "Sizi bekliyor" row, "bu şekilde doğru görebilirsin asıl sorunları".
- Owner, on that drawing: "işin özeti bu alan yığma görünüyor hem ekranı daraltıyor hemde kullanıcı deneyimi açısından kötü his veriyor".
- Owner: "kanal üst kısmını en üst bandı hariç tekrar çizermisin modernize ederek", then "yeni bir tuvalde görelim masaüstü ve mobil ile".
- Owner, on the new canvas (`plans/agent-question-stack/channel-top.html`): "Bu düzen olsun". It answers poll 455, which he said he would answer in the architect's window once he saw the drawing.
- Owner: "tamamdır ajan kartı kısmıda bağlandı birlikte plan oluştur", and "bunların önem sırası yüksek olsun".
- So:
  - the head band of a channel stays as it is;
  - the rows under it become one row: the tabs at the left, chips at the right for what the channel has to say (shared outside, while you were away, the pinned message, what waits for you); a quiet channel shows the tabs alone;
  - news does not open a row: it is a pill floating over the conversation, and the detail is one panel behind the chips, a popover on a wide screen and a sheet on a phone;
  - the bar and the question stack are built as one plan, ahead of his other requests.

## How did the architect settle it? (architect, 2026-12-24)
- The plan is `plans/agent-question-stack.md` with priority 8: above his other requests (6) and the small plans raised for the launch (7), under 9 and 10, which only he gives.
- The poll's first idea, the outside reader as a chip beside the channel's name, is dropped: he kept the head band unchanged, so that chip stands in the row with the others and keeps its words.
- The panel's parts carry the actions the old rows had and no new one; "Done" is what Close did.
- Amber means one thing in the row: something needs the reader.
- The audit or join bar, the guest bar and the era bar stay rows: each asks an act or names a mode.
- What his earlier looks settled about behaviour holds (`decisions-made-workspace-24.md`: no row for a closed link; `-34.md`: the reader's own items first; `-57.md` and issue #14196: the catch-up goes once used and comes back with news). Their drawn form is replaced by this one.
- On a short pane the open question card never leaves the conversation under 160 px (`plans/agent-question-stack-phone.md`).
- No schema, no setting, no change to the Site API.

Related: docs/memory/workflow/decisions-made.md, docs/memory/plans/agent-question-stack-top-bar.md, docs/memory/workspace/workspace-channel-catchup.md
