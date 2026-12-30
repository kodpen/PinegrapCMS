---
name: release-notes-lines-open
description: Sentences the open version's release notes must carry, collected by the architect through 2026-12-26; each names what a site's owner does or sees after the update; checked against the PR before use
---

## How is this list used?
- The session that writes the release notes takes each line, reads the PR that caused it (the PR's body holds the tried wording) and drops a line whose PR did not land. A line on consent or access says the rule and what to do, never how the fault worked.

## What does an owner read before the update, and when it was cut?
- `release-notes-lines-update.md`: free space, a bar that stays, the way out by hand.

## What does an owner do after the update?
- Take a new backup. Keep the `ENCRYPTION_KEY` line of `data/config`; a site that pressed "Reset Encryption Key" on a beta since the consent log came reads the sentence of that PR.
- After a restore on another server look at Site Settings › E-Commerce's two switches (returns, cancel) and at what was written by hand in `data/config`. A restore over a standing site needs room for a second set of its files.
- A large shop's update takes minutes; saved designs take about two minutes a GB in passes of 30 to 40 seconds (a finding of one machine, measured again before it is printed). A step that adds a key to order lines may hold that table; its PR says how long.
- A shop ticks the new events at its payment webhook (a refund's event among them).
- A site whose express order page uses the generated or the system layout, with Pay with iyzico on and its keys stored, begins to offer it there.
- After a move of the base currency the stored rates stay and fill nothing.
- A site that works with Claude: its application's key stays as it was. System Status names it, and the switch "Works only on what it is asked" in its permissions in Site Settings sets it to work for Claude's requests alone, for good. A script that uses this key outside Claude's requests then stops reaching what is not open to everyone, and changes no record of the site: use another application for your scripts. The agents of applications that were there have the same switch.

## What changes in behaviour does an owner read?
- An application newly chosen for Claude works for Claude's requests alone from then on; choosing another one is a new choice.
- A System region that shows another page shows it only to who may open that page; Site Health lists the regions this changes.
- A review or comment form starts with no star and asks for one where stars are on.
- A form made in the designer mails the option's text; classic forms are unchanged.
- An event's ticket can no longer be bought without a date.
- With Content Approval on, a content editor's change or new record made in the Page Design Studio's Preview waits for approval (the sentence tried on a sandbox stands in its PR).
- A scheduled action or a flow box built to complete form submissions asks a person first.
- A proposal of a private assistant talk decided by somebody other than its asker shows who decided it and when (beta sites).
- The checkout's marketing box and an unsubscribed buyer: the sentence of its PR.
- Sites that hold deposits in another currency: old exchange differences are reversed at the account's next movement or by the Balance card's button.
- Paraşüt: what a shop that tracks stock there does by hand for a fine unit price (the sentence of its PR).
- An incoming e-invoice with a price finer than four decimals is kept as one line with the quantity and the price in its text; the limit is named to the owner with the notes.
- An order status "Partially shipped" may appear on old orders.
- `customer.created` is announced for a customer the purchase itself makes too. Who has a webhook or an automation on that event sees more of them from the update on (#22025).
