---
name: left-out-install-notes
description: Update screen notes the schema batch of 2026.11.0 (#21213) left out because their feature was not there yet; they come back in one last step before the version is cut
---

## Which notes were left out?
- A step's `install_note()` tells what the update brings. The steps of `columns-ahead-schema-batch.md` run before their features, so they say nothing. The text in English, by the PR of the job:
- #20387: "ERP: a receipt or a payment can be marked as a deposit that is to be given back; it then covers no open invoice."
- #21606: "ERP: on an account that holds a deposit in another currency, the deposit and the open invoices each have an exchange difference of their own. One written while both were open is taken back at the account's next movement, or on its Balance card."
- #20511: "ERP allocations of a closed period stay as they were filed. What is taken back or added later is dated the first open day."
- #20584: "Cash and Bank: a new receipt or payment takes a number of its own. Those recorded before the update stay without one."
- #20596: "ERP: unit prices and stock costs have room for more than two decimals. The prices already there are not changed."
- #20607: "Cash and Bank: a bank account can hold an account number in place of an IBAN, the bank's local code and its SWIFT code. A buyer who pays by transfer reads those that are filled in."
- #20636: "ERP: money paid on the customer's behalf can be marked on products, invoice lines and expenses. Nothing already there is marked."
- #20779: "Calendar events: an event can sell several kinds of ticket that share its places, and its bookings can close before it starts. The events you already have stay as they are."
- #20780: "Products: a product can be marked as having no right of withdrawal, with the reason. No product is marked yet."
- #20823: "Returns: a buyer can ask for another size or colour instead of their money back. The returns already recorded stay money back."
- #20851: "Orders: cancelling an order lets its one-use key code be used again. Orders placed before this update do not name their key code, so theirs stays used."
- #20880: "Orders: an order now keeps the tax number and tax office it was placed with. Existing orders took the ones on their contact card, so a card changed later no longer changes an old order."
- #20878: "Orders and submitted forms: an order names the form record a product made in it, and the record names its order, from the orders completed after this upgrade."
- #20906: "Accounting: an invoice made from an order now names each of its taxes. The invoices you already have stay as they are."
- #21106: "Workspace: how often an agent may be woken in an hour is typed on its form. The agents already there keep 30."
- #21157: "Orders: each order line keeps why it was sold without tax. The lines of earlier orders stay as they are."
- #21172: "Orders: a refund is written down before the payment service is asked, so none is sent twice after a lost answer. The refunds you already have stay as they are."
- #21254: "Each option of a gender or an age group can say which of Google's values it is. The options already there go out as before."
- #20879: "Fediverse accounts whose addresses differ only in a letter's case or accent are now told apart among followers, reactions, comments, blocks and deliveries."
- #21360: "Bookings: a service can need a room or a device, and a time is offered only when one is free. The services already there need none."
- #21688: "Submitted forms: the Summary adds up a number box. For a form whose design could not be read, the totals come when the design is saved."
- #21690: "Accounting: while a deposit is held, the reconciliation letter asks for the debt and for each deposit by itself. A letter template you saved tells both in its sentence but keeps its one reply row; reset it to get a reply for each."

## Who brings them back?
- One last step before the version is cut writes the notes of the features that are in. A job keeps no step for its note alone.
- A feature that is not in by then: its line here goes, and its column goes (`columns-ahead-schema-batch.md`).
- #20642, #20801, the parts of a returned set and the hourly rates had none.

Related: docs/memory/release/columns-ahead-schema-batch.md
