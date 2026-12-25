---
name: decisions-made-product-309
description: Decisions made, product part 309 (2026-12-23, architect): an order without an address still takes one delivery note; All Offers on a phone; a gift never replaces the own saved address
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-308.md`.

## Does an order without a shipping address take a delivery note? (architect, 2026-12-23, #18689)
- Yes, one, as before the notes went by address: `ship_to_id` 0, every line, the account's own address, from the order and from its invoice. Such orders: a counter sale, an order of a shop with shipping off, an imported order without an address.
- It narrows the architect's rule of the same day, "an order with no shipped line takes no delivery note": that refused what a running shop did, a customer carrying goods away from the counter with a note.
- Narrowed (2026-12-24, `decisions-made-product-325.md`): a donation product's line enters no delivery note.
- In an order that has lines with an address and lines without, the lines with one go on their address's note and the others on none: nothing is carried for them. One note for the whole order is still refused when the goods go to several addresses.
- The rule by address: `decisions-made-schema-83.md`.

## Does All Offers keep its own phone row? (architect, 2026-12-23, issue #18745)
- No. On a phone the row's buttons were drawn over their "Action" label: the list was scoped out of the shared rule that moves the buttons beside the label, to wait for the owner.
- The exemption goes: two rules in `backend.src.css`; the screen's own files are not touched, the wide list does not change.
- Why without the owner's look at a picture: his decision on the kept screens says a change keeps or improves their look (`decisions-made-panel-3.md`), and the line is the file: a rule of the shared stylesheet reaches a kept screen (`ui/look-kept-screens.md`). An overlap is a fault, not a look.

## Is a customer's own address book record replaced by a gift's address? (architect, 2026-12-23, #18729)
- No. A signed-in customer who sent a gift under their own recipient, with another person's name and address, found their saved address replaced by that person's.
- The own record is not written when the typed first or last name differs from the record's; capitals, outer spaces and the Turkish I pairs do not count as a difference. With no own record yet the typed name is compared with the account's own; both there and different, no record is opened.
- Only the own recipient (`pg_own_recipient_is()`): a named recipient's record is updated as before. The order goes to the typed address.
- Cost: a person whose surname changed corrects the record on the Address Book screen.
