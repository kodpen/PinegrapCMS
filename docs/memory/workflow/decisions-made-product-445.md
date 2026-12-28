---
name: decisions-made-product-445
description: Decisions made, product part 445 (2026-12-28): a restore on another server (Secure Mode over http, the old server under the same address); the event tickets' key that cannot be read
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-444.md`.

## What of Secure Mode when a backup is restored on a new server opened over http? (architect, 2026-12-28, #22841)
- The restore starts with Secure Mode off and says so, with where to turn it on: else every page and the panel lead to an https address nobody answers. A restore on the site's own server is as before.
- "Opened over http" is read by the enable guard's own predicate (`waf-secure-mode-enable-guard.md`), the switch-off writes a log line, and the notice stays until somebody acknowledges it.

## What does a restore on a new server under the same address say of the old one? (architect, 2026-12-28)
- One sentence on the restore's last screen, in the bell and beside the warning in General settings, until acknowledged: turn the old server off, or its scheduled tasks, before this one goes live. It names what both would do twice, only what is on, charges first.
- Nothing is held: the owner's "Yalnız uyarı" for a copy on another address holds here too (`decisions-made-product-289.md`).

## What of the event tickets' key that cannot be read after a restore? (architect, 2026-12-28, #22841)
- An unreadable key is replaced by a new one, on such a restore or when Tickets is turned off and on; a readable key never changes. Else every order paid from then on gets no ticket. No ticket's salt or hash is touched; tickets already given still pass at the door.
- The unreadable value is kept in a row of its own. When the current key cannot be read, a kept one that opens is taken back before a new one is made.
- The replacement is one conditional write on the old value, never during completion. A completion that meets an unreadable key raises an alert in the bell; the orders paid meanwhile get their tickets and mail once a key is there.

Related: docs/memory/workflow/decisions-made-product-289.md, docs/memory/waf/waf-secure-mode-enable-guard.md, docs/memory/commerce/event-tickets-key.md
