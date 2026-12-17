---
name: decisions-made-product-242
description: Decisions made, product part 242 (2026-12-16): a flow's e-mails are not tracked for opens and clicks now; the two steps for it left the Flows plan; tracking gets its own plan after the launch
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-241.md`.

## Are a flow's e-mails counted as opened and clicked? (owner, 2026-12-16, agent channel poll 2684)
- Before: the plan of `decisions-made-product-237.md` had two steps for it, opens and clicks in the Counts view and a split's winner picked from them, written as if the mail log already counted them. It does not: `ws_scheduled_mail()` sends through `email()` with no open pixel and no link of the recipient's own; the `?t=` code carries the page and the time only.
- Asked: counting needs an open pixel, a redirect of the recipient's own, a new public address and a new table, and following whether a recipient opened is a matter of privacy and consent; build it now or take it out. Owner: "Şimdilik çıkar, sonra ayrı plan".
- Decided: not now. Both steps left the plan; a flow's Counts view shows runs only and a Split keeps the percents as typed. E-mail tracking is drawn after the launch as a plan of its own, with its consent rule.
- Running sites: nothing changes; no e-mail gained a pixel or a redirect.
