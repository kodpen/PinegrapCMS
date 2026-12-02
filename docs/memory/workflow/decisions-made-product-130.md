---
name: decisions-made-product-130
description: Decisions made, product part 130 (2026-12-01): app keys may send e-mail under their own permission, to any address; no "without approval" switch; download assistant signature check
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-129.md`.

## May an application key send e-mail without approval? (owner, 2026-12-01, agent channel poll 8, message 207)
- Before: a key never sends, it keeps a draft (#2444 answer 7, 2026-11-14; `workspace/mail-send-scope.md`).
- Asked by the architect with the shape: a permission of its own, per application, per mailbox, off by default, a confirmation that says what is allowed, a daily limit, a Site Log line. The architect proposed answers only to a conversation's own addresses.
- Owner: "yanıt bile olsa veri dışarı sızdıracak kişi kendi epostasından göndertip veriyi isterse oraya yanıt olarak yine sızdırır o yüzden her adrese olması daha makül gibi geldi bana (en azından açan kişi riski bilir sadece yanıt olduğu için güvenli varsaymaz)".
- Decided: an application allowed to may send to any address, new mails and answers. Reason: "answers only" does not stop a leak (the one who wants the data writes in and gets it as an answer) and would read as safe; whoever turns the permission on must know the risk, and the confirmation says it.
- Everything else of the shape stands as asked. An application not allowed keeps drafts as before.
- Running sites: nothing changes until an administrator turns the permission on for an application.
- Built: #12725, #12790, #12845 (`workspace/app-mail-send.md`, `api/app-mail-send-screen.md`).

## Is there one switch that lets an application do everything without approval? (owner asked, 2026-12-01, agent channel message 205; architect)
- Owner asked for a door under "Advanced" that lets an application do by itself what agents propose today (irreversible changes, product changes, sending e-mail, deleting pages, adding and deleting forms), and added: "bu mantıksızsa söyle her izin için ayrıca belirlemekte makul olabilir daha güvenli".
- Architect: no single switch. An agent reads mail, forms and pages and can be talked into things; one switch makes one leaked key or one misled agent a site-wide, irreversible fault. An ability closed to keys is opened by itself, as a named permission with its own confirmation, under "Advanced" in Application Access.
- What a key does today without approval: whatever its Application Access permissions write (pages, forms, products), and a channel agent's changes within its tier (`workspace/agent-risk-tiers.md`).
- Stays closed: routes that move money, user and account management.

## Does the download assistant check the package's signature? (owner, 2026-12-01, #12682)
- Owner (2026-12-01): the download assistant verifies the package's signature when one is published; with none it works as before and says so (`platform/download-assistant-signature.md`).

Related: docs/memory/workflow/decisions-made-product-129.md, docs/memory/workspace/app-mail-send.md, docs/memory/workspace/mail-send-scope.md
