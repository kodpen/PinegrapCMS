---
name: decisions-made-workspace-93
description: Decisions made, workspace part 93 (2026-12-24): the agent questions that wait for a person as a stack of cards above a channel's message box; an answer drops into the conversation as a line
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-workspace-92.md`.

## How do the agent questions that wait for a person show? (owner, 2026-12-24, to the architect)
- Before: an agent question was only its box in the conversation, at the place it was asked; in a busy channel it scrolled away. He sent two pictures of a stacked question card docked above a message box.
- Owner: "ajan sorularını kanalda bulamıyorum normal kanal anketlerini bozmadan sadece ajan sorularını attığım görsellerdeki gibi stack oluşturabilir mi? bizim arayüze uyarlarız modern yolla".
- Owner: "üst üste gibi stack görünümünü atlama olur mu. en fazla 4 stack görünsün soru fazla bile olsa ama öyle olsun yanıtladıkça stackler 4 altına inince eksilmeye başlasın".
- Owner: "ajan soruları, ilgili kişiye bu şekilde gelsin eğer sorulan kişi sen değilsen soruları aynı şu anki gibi görüntülesin".
- Owner, on the first drawing: "stacklar 1/6 iken stack altta, işaretlenen üstte olsun. birde derinlikler fazla derin olmuş özellikle mobilde derinlik çok fazla. animasyonu da olsun basitten", and "tamamen alta katlanmış stack oluşturmasın veya derinlikleri baya azaltalım".
- Owner: "birde gönderdiğinde kanala düşsün 2. attığım görseldeki gibi yapışık kalması sorun".
- Owner: "total genişliğe bir düzeltme yapmak lazım işçiler mesaj kutusu kadar yaparsa ajan sorusu fazla uzun olur. maks genişlik vermek lazım".
- Owner, on the phone's drawing: "en kötü collapse edilmişken mesaj yazma alanı üst kısmında durmalı"; and on the stack's "Sizi bekliyor": "onda da güncelleme yapalım" (both in full: `plans/agent-question-stack-phone.md`).
- So:
  - the agent questions that wait for a person stand as a stack of cards right above the message box of the conversation they were asked in; a person's poll is not changed;
  - only a person the question asks gets the stack; everybody else sees the question as before, in its box in the conversation;
  - the open question is the card on top, the others show as thin layers under it, four layers at most however many wait, fewer as fewer than four wait;
  - the layers are shallow, shallower still on a phone; a stack folded to its one line draws none; the change from one card to the next is a simple motion;
  - an answered question does not stay on the stack: the answer drops into the conversation;
  - the stack has a width it never passes, however wide the message box is;
  - folded, and always on a phone, it is a line above the message box, never over it.

## How did the architect settle it? (architect, 2026-12-24)
- "Drops into the conversation" is a line written at the end of the question's conversation, "<name> answered" with the question and the answer, that everybody there reads. It is written wherever the answer is given, the stack or the box, so the two never differ.
- The line is a system line, not a second decision: the answered question stays the one entry of the Decisions tab and the memory index. Until now an answer wrote no line (`workspace/poll-agent-question.md`).
- The width is 38rem at most, at the message box's left edge, a little wider than a poll (34rem, `--ws-flow-col`): the owner found the card narrow on a live site (2026-12-25).
- The question's own box in the conversation stays; the stack is a second place to give the same answer under the same rules.
- No schema. The plan: `plans/agent-question-stack.md`, the drawing beside it until the screen is built.

Related: docs/memory/workflow/decisions-made.md, docs/memory/workspace/agent-questions.md, docs/memory/workspace/poll-agent-question.md
