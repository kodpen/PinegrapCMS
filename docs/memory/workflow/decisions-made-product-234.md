---
name: decisions-made-product-234
description: Decisions made, product part 234 (2026-12-14): the assistant's leave for a job, its steps on the Artifact Canvas, who may use assistants, usage by person, the dashboard card, who draws a video
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-233.md`, which holds the talk itself.

## May the assistant apply a job's steps without asking each time? (owner, 2026-12-14, poll message 2290: "Olsun, geri alınamayan işler yine sorulsun")
- Yes, when the person says so for that job. Before a job of several steps a card asks; "For this job" lets its steps be applied as they come, "This time" lets one, "No" none. A quiet line under it takes the leave back.
- A step that cannot be undone asks every time, leave or not: deleting, sending (a mail, a message to a customer, a post), a payment or a refund.
- The assistant acts with the asker's own rights: "kullanıcının izinleri doğrultusunu işlem yapma izni ile söyleneni yapma. Örneğin ürün ekleme, detayları ismi ve görseli üretilmesi dahil".
- This widens `decisions-made-product-201.md` ("a change still reaches the site only through a card a person approves"): the approval may now cover one job. Work the assistant starts by itself stays out, as decided there.

## How do the assistant's steps reach the Artifact Canvas? (owner, 2026-12-14, poll message 2297: "Doğrudan işlensin, geri alınabilir")
- The canvas's right panel gets an Assistant tab. A step is applied to the open canvas at once and is one undo step of the canvas; nothing is saved until the person presses Save.
- Not chosen: a proposal card for each step, as in the Studio.
- His words: "tasarım stüdyosu ve artifact canvas ta tam denetim istiyorum." What it makes there is offered in the talk as a card that opens it; a document can be saved as a note or sent to a channel.

## Who may use the assistants, and who sees the use? (owner, 2026-12-14, poll message 2293: "Evet, böyle olsun")
- One switch a person, "May use assistants", on by default: "Kişi başına tek anahtar". Off: no Assistant button, tab or row; a channel naming gets no answer, the person is told so in a line only they see. No daily limit for a person.
- Site Settings › Assistants and agents gets "Use by person": requests, tokens, share and the last question's time for each person, for the Administrator role. Figures only, never a talk's text: "Kişi bazlı rakam, metin yok".
- The dashboard's Assistant card keeps the daily digest; its field opens the docked panel with the same talk.

## Who draws a video the assistant makes? (owner, 2026-12-14, agent channel)
- The server where the host can, else an open panel tab in the background: "sunucu cizebilsin. Cizemezse asistan js ile arkaplanda çizeceği bir uçta bırakalım hem görsel hem diğer öğeler için kullanışlı olur".
- The same two ways as the translated videos (`decisions-made-product-195.md`); the open tab draws pictures and other pending pieces too.

## What did the architect choose inside these?
- Architect (2026-12-14): the first version's assistants are Pinegrap AI and Claude, the two that already answer without a channel; an application or a model assistant joins later.
- Architect (2026-12-14): one assistant does the whole job itself; it hands nothing to another assistant. An answer offers links to a screen or a record and never moves the person there.

## What does the store do with a PayTR payment of an earlier attempt? (owner, 2026-12-15)
- "Siparişi bul ve tamamla": the order is found from the merchant_oid's `PG<id>T` prefix; with a valid signature and the order's amount it is completed. Otherwise the safe answer stays (nothing done); an order already completed is never completed again (`commerce/payment-driver-paytr-attempts.md`).
