---
name: decisions-made-product-173
description: Decisions made, product part 173 (2026-12-06): the checkout's billing and shipping form readers take only fields of their own kind; a page type change still keeps a custom form's fields
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-172.md`.
- This one is the architect's, a technical choice; it was not asked of the owner.

## Which fields does the checkout's custom billing form show on a page that was a custom form? (architect, 2026-12-06, agent channel message 782, #13895)
- Found by a bug hunt: a custom form page with no submitted form, set to Billing Information with "Custom Billing Form" on, showed the old form's fields at the checkout's billing step and in "Edit Custom Billing Form". A page type change keeps the page's `form_fields` rows (`form_type` 'custom'), and `get_billing_information.php` read them by page alone.
- Decided: each reader of a checkout form takes its own kind. The billing reader takes `form_type` 'billing' and the shipping reader 'shipping', as the two billing readers in `includes/fn/content.php` and the fields screen already do.
- Kept: nothing is deleted and `pg_page_type_change_leftovers()` stays. A page set back to Custom Form finds its fields again.
- Not chosen: dropping the custom form's fields at the type change when the form has no record. It deletes an operator's form on a change that can be taken back, and heals no site already in this state.
- The fix checks whether an old version ever wrote a billing or shipping field with an empty `form_type` and names what it found in its PR; if one did, the reader takes the empty kind too, a 'custom' row never.

## What does it change for running sites?
- No schema, no row removed. A site with such a page stops showing the stray fields at checkout; values already stored on orders stay.

Related: docs/memory/workflow/decisions-made.md
