---
name: decisions-made-product-411
description: Decisions made, product part 411 (2026-12-27): card numbers kept in saved Order Reports, "Remember" in a channel a guest reads, the key of the application chosen for Claude
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-410.md`.

## What happens to full card numbers kept in saved Order Reports? (owner, 2026-12-27, poll 10479)
- A saved Order Report's "Card Number" filter could hold a full number. The architect had ruled that a new save keeps the last four digits only.
- Asked about the ones stored already, he chose "Güncellemede bir kez kesilsin": the update cuts them to their last four digits once. It cannot be undone; the report keeps working, since a processed order holds the last four only and is matched by them.
- Not chosen: "Yalnız uyar, kesmeyi personele bırak" (the way of poll 483 for old orders) and "Dokunma".
- One data step of the open version, no schema: a second run changes nothing, it counts the reports and writes no number anywhere.

## Does "Remember" hold in a channel a guest reads? (owner, 2026-12-27, poll 10483)
- His decision of 2026-12-14 lets an assistant named in a channel read the asker's own past when the asker allows it. Asked whether that holds where somebody from outside the team reads the channel, he chose "Konuk varken de geçsin": the asker's consent is enough, as before.
- The option's own sentence binds: in lines from the asker's past, contact values (e-mail, telephone, address) are masked while a guest reads.
- Not chosen: the architect's "Konuk varken geçmesin" (no past is read there; the assistant offers the person's own talk).
- Before the release: everything read from the asker's past there carries the warning to the answerer, masked or not, and a piece written like an address is cut. The cut goes by form, so a plain place name stays: the warning is the guard, the cut the second one.

## For whom does the key of the application chosen for Claude work? (owner, 2026-12-27, poll 10491)
- The key of the application chosen for Claude in Site Settings worked for calls that name no request too, so the rule that ties what Claude reads to its request did not bind that key.
- He chose "Yeni seçimlerde; eskiler uyarılsın": a newly chosen application's key works for Claude's requests alone. Where an application is chosen when the site updates, the key stays as it is, System Status says so, and an administrator tightens it with one press in Site Settings.
- Not chosen: the architect's "Evet, çalışan sitelerde de", and "Hayır, anahtar bugünkü gibi kalsın".
- The architect's, with it: changing the chosen application counts as a new choice; the press is one way, its confirm names what stops (a script using the key outside Claude's requests) and says to use another application for scripts; the line in System Status is a notice, no daily mail; no schema; a new install starts tightened.
- The mark "Works only on what it is asked" of the application agents that exist takes the same road: it stays off, System Status names them, one press turns it on.
