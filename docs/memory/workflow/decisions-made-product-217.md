---
name: decisions-made-product-217
description: Decisions made, product part 217 (2026-12-12): the Product screen's barcode panel title, the folding Details and the two quantity choices in their own groups (ES6) may land
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-216.md`.

## May the Product screen change as the second ease round's step ES6 draws it? (owner, 2026-12-12, agent channel poll 114, message 1858)
- How it came up: the Product screen is a kept screen (`ui/look-kept-screens.md`): a change in `product_builder.php` lands only after the owner has seen its picture. The second ease round's step ES6 (#15211, `ui/product-ease-second-round.md`) changes three places of it.
- What he was shown: nine pictures in the agent channel (messages 1845 to 1854), today and new, the dark theme and a 360 px phone.
  - The side barcode panel gets the title "Barcode"; "Edit Template" moves under the buttons as a link.
  - In the Description card Details folds with a state line ("Empty" / "Filled") and opens by itself when it holds something; the card is 520 px high where it was 809.
  - The two quantity choices sit in their own groups: the one of Submit Form and Add Comment in a group of its own under them, the one of Product Form inside Product Form; both carry one heading that asks what happens when the customer buys more than one (the labels are the PR's).
- What stays: no field is removed, every posted name and default is the same (`ui/panel-ease-round-rules.md`).
- Owner (2026-12-12), asked the poll's question in the architect's session: "Onaylıyorum".
- Settled: all three changes land with ES6's PR. A later change in `product_builder.php` is shown to him again.
