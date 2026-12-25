---
name: decisions-made-product-312
description: Decisions made, product part 312 (2026-12-23): an incoming e-invoice whose supplier address is too long still opens the account, cut and said; Pinegrap AI changes an e-mail's state
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-311.md`.

## Is an incoming e-invoice refused when the supplier's address is longer than the account holds? (architect, 2026-12-23, #18813)
- No. The supplier's account is opened with the first 255 characters; the review screen warns before "take in" and the draft after it, each showing the part left out. The full address stays on the document.
- Why not refused as a customer's account is (#18694): a customer's account is typed by the site's own people and can be typed shorter; an incoming e-invoice is the supplier's document, already issued, and a bill is not held back for an address. The fault was the silence, not the cut.
- The cut counts characters and never ends inside one. An account that exists, matched by its tax number, is not rewritten by a later document. Another field shortened the same way gets the same warning.
- A longer column is a schema change: the owner's, a candidate after the launch.

## May Pinegrap AI change an e-mail conversation's status, and how does it name an e-mail? (owner, 2026-12-23)
- Owner (2026-12-23), after asking it to mark automatic notices as needing no answer: it reads e-mails but cannot answer them or change their status, and this is to change; it named e-mails "78, 74, 73", a numbering that means nothing to a person, and should name the e-mail itself.
- Decided: a conversation's status and holder are a change Pinegrap AI proposes, many at once as one proposal, applied by the person who asked; "no answer needed" is status closed; a send still asks every time. In an answer an e-mail is named by its card's tag, drawn with the subject and the sender, never by an id.
- Plan `plans/pinegrap-ai-mail-actions.md`, steps MA1 to MA3.
