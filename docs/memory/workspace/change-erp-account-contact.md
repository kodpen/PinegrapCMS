---
name: change-erp-account-contact
description: The change kind erp_account sets an account's contact, discount rate and "Uses the prices of": its checks, what a contact's card fills, all or nothing, who reads what
---

## How does an assistant make an ERP account from a contact?
- The kind `erp_account` takes `contact_id`, `discount_rate` and `price_account_id` on a create and on an update (PR #21427). Before, the account had to be linked and priced by hand on its screen.
- All of it is in `includes/workspace/change_erp_account.php` (`ws_change_ea_*`), loaded by the kind's own branches of `changes.php`; it writes through the functions of the account screens, in their order.
- The price rows of single products are not part of the kind.

## What does the contact's card fill?
- On a create alone, what the proposal left out: name and taxpayer type for whoever may choose the contact; e-mail, phone, address and tax fields only when `erp_contact_search_scope()` answers `all`. The account screen fills them for a `names` viewer too, unseen; here the card would have to show them.
- An address too long, a wrong tax number and one another account has are left out; the card says so to a reader who may open the contact.
- The stored proposal holds the names of the filled fields and a keyed fingerprint (`card_mark`), never a value: stored fields are handed whole to a second model and to card answers. The values are read again for each reader and at the press.
- The contact edited in between: the press is refused and the account is asked for again.

## Who may do what?
- The contact is asked with the rights of the person who asked, and at the press with those of the person who presses. The Workspace viewer's rights are named `erp`, `erp_readonly`, `contacts`, the ERP's scope reads `manage_erp` and so on: `ws_change_ea_scope()` translates. A viewer handed over untranslated reads as `none`.
- A contact with an account is refused with that account's number and name, so the assistant proposes an update of it.
- The kind is tier 3: only a person's press, no undo (`workspace/agent-risk-tiers.md`). The three fields are in the kind's `card` list: `ws_change_fields_off_card()` leaves them out of bulk changes, flows (steps and conditions), scheduled changes and the drawer, and a job or an app that names one is refused.

## What if a write is refused in the middle?
- `ws_change_ea_save()` writes in one transaction: a create saves, links, sets the price account, then the discount; an update links first. Everything is asked before the first write, and a refusal of the database rolls all of it back and is said.

## When does the card warn?
- The account is a supplier's, or it has a discount or prices of its own while it uses another account's: the sentence of `erp_account_price_list_refusal()`.

## How is it tested?
- `tests/workspace_change_erp_account_test.php`, over the made-up ERP of `tests/helpers/change_erp_account_run.php`.

Related: docs/memory/ui/erp-contact-search-rights.md, docs/memory/erp/erp-account-contact-link.md
