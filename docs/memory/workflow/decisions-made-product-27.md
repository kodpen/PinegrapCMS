---
name: decisions-made-product-27
description: Decisions list, product part 27 (2026-11-04 midday on): image editor rail groups, Import, SVG layer, context menu; group-join triggers; no Delete for a store credit card on the gift card screen
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; its Parts line lists the files. Entries name the issue, the date and the reason.

## Image editor: rail groups, Import, context menu (2026-11-04)
- Owner (2026-11-04, image editor steps E23b, E31, E32; `ui/image-editor-overview.md`):
  - (1) the rail gets two group items with a mode switch at the top of their panel: Fotoğraf (Crop, Adjust, Redact, Frame; later E27's area selection and E28's background removal) and Vektör (pen, scissors, shape builder, warp; later E26); Fotoğraf opens the mode used last, Crop the first time; Select, Canvas, Draw, Text, Sticker and Animate stay single items, Layers at the foot; this widens the 2026-11-03 Vektör item (`decisions-made-product-29.md`);
  - (2) an Import button in the top bar adds content from this computer or from the site's Files: pictures, SVG as one vector layer that Break apart splits into its elements, video once the video layer (V2) lands, the plan's order unchanged;
  - (3) a context menu on the stage, the rail items and the scenes (right click, a long press on touch), its items following the tool and the selection.
  - Reason: with 15 rail items the labels gave way to icons below 1440×900; nine items keep them; a photo had no way to add a picture; frequent commands reach the pointer, and a scene could not be deleted from the keyboard or a menu.

## Contact group filled by rules: "joined a group" starts flows and campaign profiles once per contact (#6599, owner, 2026-11-04)
- Decided (owner; contact groups filled by rules, `core/audiences-overview.md`): both triggers the plan named are added, and each runs once per contact who joined. Flows get the event `contact_group.joined` (outputs `contact_id`, `group_id`, `group_name`; filtered by group, dynamic groups named with their kind in the pick list); campaign profiles get the action `contact_group_joined` with a group picker, one mail per joined contact under the purpose rules of every profile mail. Both fire from the one seam every door and the recompute pass through (`pg_announce_contact_group_members()`), so a hand edit, a form, a product sale and a rule pass behave alike; the first pass after a switch to dynamic fires for every matching contact, as ticking them by hand would. A large change queues one workspace event row per contact and drains through the existing event run. Running sites change nothing until a profile or flow picks the trigger. Reason: a group filled by rules is useful only when something listens to it, and a run per change cannot name the contacts (`{{trigger.*}}` takes scalar values only). Refused: the Flow event alone, one run per change, dropping the triggers from the plan.
- Architect: the ENUM append is in `decisions-made-schema-10.md`; `contact_group.members_changed` stays the webhook event, unchanged in name and payload.

## May a store credit card be deleted from the gift card screen? (#6688)
- Owner (2026-11-04): no. On Edit Gift Card a card with `gift_cards.user_id` > 0 has no Delete button; a note in its place says the credit is voided on the customer's screen (`edit_user.php#store_credit`), and a posted `submit_delete` for such a card is refused on the server. Ordinary gift cards (`user_id` = 0) are deleted as before. Reason: Delete removed the row with only a Site Log line, so the customer's credit vanished with no `pg_audit()` line and the redemption history (`applied_gift_cards`), the customer's list and the audit trail's link broke; `pg_credit_void()` keeps the row, writes the note and the audit line and is guarded against a concurrent spend. Refused: deleting with an audit line (records the loss, does not prevent it).
