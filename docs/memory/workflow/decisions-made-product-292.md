---
name: decisions-made-product-292
description: Decisions made, product part 292 (2026-12-23, architect): an unreadable saved card is no failed payment, the unavailable page retries twice, a group restored without its parent, an event place gone
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-291.md`.

## Is a saved card the site cannot read a failed payment? (architect, 2026-12-23, #18306)
- Before (tried on a sandbox): on a site opened with a new encryption key, a renewal whose saved card could not be read counted as the customer's failed payment: the subscription went overdue, a "payment failed" e-mail was prepared, and after the tries of day 1, 3 and 7 it ended. A site moved to a new server did the same.
- Architect (2026-12-23): it is not the customer's failure. The renewal waits as it is: no overdue state, no try counted, no e-mail to the customer, the subscription does not end.
- The team gets one operations alert (`pg_ops_alert()`): how many subscriptions wait and why; it is not repeated on every run. Once the key is back the renewals go on by themselves.
- "Cannot be read" means the sealed value's check fails. An older value that opens to nonsense under a wrong key still goes to the gateway and fails as before; accepted, and said in the PR (`core/sealed-values-census.md`).

## Does the "unavailable" page try again by itself? (architect, 2026-12-23, after #18172)
- Architect (2026-12-23): yes, on a page a browser asked for with GET only, and at most twice a tab. It waits the answer's `Retry-After` plus up to 10 seconds, and only while the tab is visible. No endless refresh, no meta refresh.
- An inline script only where the page's content security policy lets it run. The maintenance page is not changed (`platform/maintenance-mode-health.md`).

## Where does a product group go when it is restored and its parent is in the Recycle Bin? (architect, 2026-12-23, #18203)
- Before (tried on a sandbox): the restore said "restored", but the group showed neither in the catalogue tree nor in the bin; with the parent deleted for good it could not be reached.
- Architect (2026-12-23): under the root, as the File Manager does with a folder (`core/explorer-restore-notes.md`); the answer names the group and says why. The bin's list says the same before the restore, from the same pure function.
- The API follows. An upgrade step moves groups already lost this way to the root and writes their count and names to the Site Log, and which of them arrive enabled.
- The step moves every live group whose direct parent is in the bin or gone, with what is under it, to the end of the root's order, its status unchanged: the storefront reads only `enabled`, so switching one off could close an address that is open today. The target comes from the restore's function; a second run finds nothing.
- Such groups also came from the new product screen's group mode, the product import and a template's installation. Each is fixed as its own bug: a live group is never made under a binned or missing parent, it goes under the root and the answer says so; a binned group never matches by name.

## What happens when an event's last place goes while a shopper is paying? (architect, 2026-12-23, #18222)
- Answered by the owner's rule for stock (poll 172, `decisions-made-product-86.md`: a warning, no lock, no automatic refund). The order completes as submitted, the places left stop at 0, the team gets the `oversold` bell. Showing on the order screen how many places were asked and how many there were, and giving back only the places taken on a cancel or return, needs a column: asked of the owner (agent channel poll 372, message 5667).
- Holding a place while a payment runs needs a new yes from the owner (`architect-open-items-2.md`).

Related: docs/memory/commerce/stock-holds.md, docs/memory/waf/db-guard-hunt.md, docs/memory/commerce/api-catalog-recycle-bin.md, docs/memory/core/sealed-values-census.md
