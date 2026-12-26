---
name: decisions-made-product-297
description: Decisions made, product part 297 (2026-12-23, architect): a gone owner's flow, a product copy's barcode, the checkout's Orders group, a restarted membership's group, a member row's end date
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-296.md`.

## Who sees a paused flow whose owner's account was deleted? (architect, 2026-12-23)
- Follows `decisions-made-product-291.md`: the flows list was to say the owner's account was deleted, but a paused flow shows only to its owner and to whom it is shared (`workspace/workspace-flows-shares.md`), so nobody read the sentence.
- Manager and above (Designer and Administrator too), enabled accounts that open the Workspace, see such a flow in the flows list as a row only: its name, its state and the sentence. They are "the Workspace's managers" who get the notification; its link opens that list.
- The row does not open: no drawing, no box contents, no run, publish or share. `ws_flow_access()` is not changed; a pure measure of its own gives the row. The same people may delete it from the row, or take it over (below).
- Owner (2026-12-26, agent channel poll 550): a flow whose owner left the team, is disabled or deleted can be taken over by Manager and above from this row. Whoever presses "Take over" owns it; it arrives paused and runs once they publish it with their own rights; the shares stay (`workspace/flow-owner-takeover.md`).
- The row stays as it is until then, and an ordinary User or a person it is shared with has no button.

## Does a product copy keep the barcode? (architect, 2026-12-23)
- No. A copy's `gtin` is empty on Duplicate, Duplicate Products and Duplicate Product Group, and the notice says so. A GTIN names one trade item and the copy is another; `product_barcodes` rows were not copied either (`commerce/duplicate-products-hunt.md`).
- Whether a copy starts published and with the original's stock count is the owner's (agent channel poll 374, message 5676).

## How does the checkout find its "Orders" contact group? (architect, 2026-12-23)
- Before (read in the code): the group was looked up by its name; once renamed, the next order made a second "Orders" group and the buyers were split.
- By an id kept in `config_text` (`data/config-table-no-varchar.md`), through one function for `express_order.php`, `billing_information.php` and `submit_order.php`. With no id yet the group named "Orders" is taken and its id written; with none, one is made.
- A group deleted or in the Recycle Bin is replaced by a new one. No upgrade step; groups already split are not merged.

## Does a save that restarts an ended membership put the contact back into its group? (architect, 2026-12-23)
- Yes, as a renewal does: when `pg_membership_ended()` was true before the save and is not after it. The notice says so.
- The group box of the same save is not read: an expired member was taken out of the group, so the box is empty when the form opens. Whoever does not want it unticks the box in a later save.
- One pure function decides, for the contact form and every other path that writes the end date. The e-mail consent is not changed.

## What does the contact import do with a member's end date it cannot read? (architect, 2026-12-23)
- A member row whose end date is filled but cannot be read is not imported, and the result list says why. `2020/12/31` and a date with a time are read. A blank cell still means no end. Rows imported before are not repaired.
- What a recurring payment's end does to the membership: `decisions-made-product-298.md`.

Related: docs/memory/commerce/membership-expired-activation.md, docs/memory/workflow/decisions-made-product-26.md
