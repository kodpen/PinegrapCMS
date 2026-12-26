---
name: decisions-made-product-400
description: Decisions made, product part 400 (2026-12-26, owner polls 570, 572, 573, 574, 577): a checkout box's marketing answer, units not in the shop, an assistant's standing permission, a fine price
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-399.md`.

## Is a signed-in buyer's marketing answer in a checkout box written? (owner, 2026-12-26, agent channel poll 570)
- "Evet, ikisi de yazılsın": the answer of the e-mail box and of the SMS box is written on the contact and in the consent log, yes and no, also where the contact is not updated or the page has no "Update my contact info" box.
- Architect: one rule at every checkout door, the box as the page drew it for that buyer: drawn empty for somebody who refused, so a yes there lifts the refusal; drawn ticked for somebody who was never asked, and it is a yes (owner, 2026-10-28).
- Architect: a no is written under the contact's own address whatever was typed. A yes is written only where the typed address is the contact's, or the contact has none; a yes beside another address writes nothing. The same for a mobile number.

## What counts as shipped on a line with units not in the shop? (owner, 2026-12-26, agent channel poll 572)
- "Yalnız mağazadaki adet sayılsın": at Mark as shipped, Import Tracking Numbers, the API and ShipWorks a line nobody typed units for counts the units the shop holds; the rest stays on the waiting lists.
- It narrows polls 264 and 44 ("every line shipped in full") to lines whose units are all in the shop. A figure somebody typed is never written over.

## May an assistant put a product on or off sale, or switch an offer, without a press? (owner, 2026-12-26, agent channel polls 573 and 577)
- Poll 573, his words: "bir kez kalıcı izin verilirse yapsın verilmemişse her seferinde onay alsın. (izin kartında izin ver öncelikli yanında kalıcı olarak izin ver seçeneği)".
- So both changes ask every time at every door (a tier 2 application in a channel, a talk's leave, an assistant's job in a flow); the card has "Allow" (filled), "Allow for good" beside it, and "No".
- Poll 577, "İzni veren kişi ve o asistan için": a standing permission holds for its giver's own work with that assistant. Not chosen: the whole site for everybody's work.
- Owner, the same day in the channel: "bu izin ayrıca istenirse ayarlardan genel anlamda verilebilir olsun rol 1 ve 2 ile". Settings, the Assistants tab: two switches for each assistant, off at the start, switched by roles 0, 1 and 2 (architect's reading of the roles).
- Architect: for an application working by itself in a channel the permission is the channel's, given by a channel manager who may make the change; a tier is never lifted by it. Only these two changes have the button. Table: `decisions-made-schema-127.md`.

## What does the shop charge for an account price finer than a hundredth? (owner, 2026-12-26, agent channel poll 574)
- "En yakın kuruşa yuvarlansın": the shop, the cart, the counter sale, an API order and a subscription charge it rounded to the nearest hundredth; the ERP invoice keeps the fine price. Not chosen: not applied in the shop; rounded down.
- Architect: a price that rounds to 0.00 is never read as "no price".

Related: docs/memory/workflow/decisions-made-schema-127.md, docs/memory/plans/erp-fine-unit-prices.md
