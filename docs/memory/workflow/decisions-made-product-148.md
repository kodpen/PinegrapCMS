---
name: decisions-made-product-148
description: Decisions made, product part 148 (2026-12-02): a visitor not signed in changes the address on the e-mail preferences page only through a confirmation link sent to the new address
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. An earlier part: `decisions-made-product-147.md`.

## How does a visitor who is not signed in change the address on the e-mail preferences page? (owner, 2026-12-02, agent channel poll 30, message 430)
- Before: the page a campaign e-mail's signed link opens (`email_preferences.php`) took a new address from a visitor who was not signed in and wrote it at once to every contact of the old address. Nothing proved the new address.
- So whoever held the link (a forwarded e-mail is enough) could turn the record to somebody else's address, who then got the campaigns without ever agreeing, on a double opt-in list too.
- How it came up: the bug hunt of newsletter sign-up and list subscriptions, #12917.
- The question, with the ways offered: a confirmation link to the new address; no change without signing in; as it is.
- Owner: "Yeni adrese onay bağlantısı".
- Decided: the new address does not take effect on save. A confirmation e-mail goes to it, and the address changes when the button on the page its link opens is pressed. Until then the campaigns go to the old address.
- Architect (2026-12-02): the other preferences of the same save (the lists, all e-mail off) are stored at once. The page says one sentence whether or not the new address is known to the site, so it never tells which addresses are contacts.
- Architect (2026-12-02): that the new address is another contact's is said only on the confirm page, to whoever reads the new address's mail. At most one confirmation e-mail a day goes to an address, so the form is no way to mail strangers. The link is signed, stateless and runs out, as the double opt-in link does.
- Not changed: a signed-in member changing the own address on the same page; the one-click unsubscribe; the preferences link itself.
- Running sites: nothing stored changes and no update step is needed; only the moment of the change moves, from the save to the confirmation.
- Plan: `plans/email-preferences-address-proof.md`, step EP1.

Related: docs/memory/workflow/decisions-made-product-147.md, docs/memory/plans/email-preferences-address-proof.md, docs/memory/core/form-double-opt-in.md, docs/memory/workflow/bug-hunt-areas-newsletter.md
