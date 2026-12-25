---
name: decisions-made-product-328
description: Decisions made, product part 328 (2026-12-24): global first; an assistant asks for a permission it lacks in every window; a gift card counts when spent (poll 437); no item condition (poll 440)
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-327.md`.

## Is the product decided for one market? (owner, 2026-12-24, agent channel message 7036)
- Owner: "yazılımı global ölçekte olduğu sık sık atlamiyor ve Türkiye pazarına gibi bakılıyor bu global öncelik mottosu atlanmasin".
- Global first: a default, a wording and a rule hold for a shop anywhere. What one country asks for (a tax rule, an electronic document, a payment habit) is that country's rule, switched on by the country, never the default. How the architect asks with it: `architect-verifies-before-asking.md`.

## What does an assistant do when it lacks a permission? (owner, 2026-12-24, said to the architect directly)
- How it came up: the Flows gallery's AI card drew a "Write a post" box that could not run, as Pinegrap AI's application lacked the permission to add form records; only the Problems list said so.
- Owner: "bu senaryoyu başka alanlarda da yaşamak istemiyorum izne ihtiyacı varsa asistan sorar bu kadar basit. asistan penceresi aslında tek tip sadece kanaldaki direkt mesaj alanı farklı o da ekranı görmesi vs. gereksiz olacağı için ancak asistanın diğer kabiliyetleri genel olarak ortak olmalı".
- So in every assistant window Pinegrap AI and Claude ask for the permission where the work stops, and the windows offer the same abilities; a channel's direct message leaves out only what has no use there. The gallery's card loses its field and opens the Assistant column. Plan: `plans/flow-draft-in-assistant.md`. It widens `decisions-made-product-207.md`; the permission is still given only by a person's yes.

## When does a gift card's money count? (owner, 2026-12-24, agent channel poll 437)
- Asked: a card sold for 100 and an order of 100 paid with it showed net sales of 200 (#19499).
- Owner: "Kart harcanınca sayılsın". A sold card is no sale and no profit in Profit and loss and Profitability; the order it pays is.
- The architect's readings: Order Reports and the API's sales figures keep the subtotal and add "Gift cards sold" and "Net sales" (#19678); figures of what customers paid (orders list, dashboard) stay and say so.

## Does a product get a condition (new, used, refurbished)? (owner, 2026-12-24, agent channel poll 440)
- Owner: "Bugünkü gibi kalsın". No `products.item_condition`; the product feed and the structured data go on saying "new" (#19346).

Related: docs/memory/workflow/decisions-made-product-327.md, docs/memory/workflow/decisions-made-product-207.md, docs/memory/plans/flow-draft-in-assistant.md
