---
name: decisions-made-product-169
description: Decisions made, product part 169 (2026-12-05): a walk-in queue number called anew after Not here or Send to another service gets the "it is your turn" message again; one called message for each call
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-168.md`.

## Does a walk-in queue number called a second time get the "it is your turn" message again? (owner, 2026-12-05, agent channel poll 54, message 685)
- Found by a bug hunt (#13709): each of a number's notices (taken, ahead, called) went once, three at most. A number moved back by "Not here", or sent to another service, was called the second time with no message; only the lobby screen and the person's own page showed the call. The person who was away at the first call was called silently and then left as not here.
- Asked with three ways. Owner: "Her yeni çağrıda gitsin".
- Decided: a number that went back to waiting gets the called message again when a desk calls it anew, with that desk's name. The rule is one called message for each call, in place of "at most three".
- Not chosen: "Yalnız geri alınana gitsin" (the second message only after a move back, four at most); "Üç ileti kuralı kalsın" (the second call stays silent).

## What stays as it was?
- "Call again" on the desk sends no message.
- The "N are ahead" message goes once for a number, also after a move back or a transfer.
- The notices are service messages of kind `queue`: no marketing consent, no promotion in them (`decisions-made-product-94.md`).

## What does it change for running sites?
- A place with SMS notices on pays for one more message for a number it moves back and calls again, and for each call after a transfer. A move back happens once for a number.
- No schema change, no migration step, no setting.

## What are the architect's readings, not his words?
- The called bit is cleared in the same write that puts the number back to waiting, so a call still sends its message once.
- After a transfer the message carries the number's new letter and count.

Related: docs/memory/workflow/decisions-made.md, docs/memory/commerce/walk-in-queue-notices.md
