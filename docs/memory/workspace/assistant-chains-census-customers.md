---
name: assistant-chains-census-customers
description: Census of assistant chains, a wholesale customer welcomed: ERP account, contact link, prices, group, login, mail; the functions, their refusals and what the kinds lack
---

Read in code on 2026-12-26, not tried: findings, not rules. Paths are under `pinegrap/`.

## What holds for every line?
- ERP screens ask `validate_erp_access()` (`includes/fn/auth.php`); area `write` refuses the read-only accountant. The `erp_*` functions ask no right: a step asks it. Kinds of right `erp` add `ws_change_erp_readonly_refusal()`.
- A step that reads or links a contact asks `erp_contact_search_scope()` for it first (`ui/erp-contact-search-rights.md`).
- No screen of the core takes wholesale applications. An application programme's decision is `pg_application_decide()` (`includes/fn/application_decisions.php`), no kind.

## The ERP account?
- `add_erp_account.php`: `erp_account_save()` (`includes/erp/accounts.php`), which itself refuses only an empty name and a too long address. Tax number, payment days, currency and a contact linked elsewhere are checked inline on the screen.
- From a contact: `erp_account_for_contact()` returns the account there is, or makes and links one; 0 when it could not. The shortest step for this chain.
- No mail. Way back: status passive; an account is never deleted.
- Kind `erp_account`: create and update there, tier 3, with its own tax number check. Missing: the contact, opening balance, price list, discount.

## The link to the contact?
- `erp_account_link_contact()`; contact 0 unlinks. Refuses a contact linked to another account, by name. No kind.

## Prices and discount?
- `erp_account_prices.php`, functions in `includes/erp/price_lists.php`: `erp_account_discount_save()` (0 to 100 percent), `erp_account_price_pointer_save()` ("Uses the prices of"), `erp_account_prices_add()`, `erp_account_prices_save()` (both values empty removes the row).
- `erp_account_price_list_refusal()` says when the list has no effect; the screen only warns. Way back: the old value. No mail, no kind.

## The customer's group?
- Kind `group_members`, as in the forms file. Kind `contact_group` makes a group, but not its minimum order (`pg_minimum_order_save()`, `includes/fn/minimum_order.php`) nor its fill rules.

## The login account?
- `add_user.php`, manager and above, a role below one's own: `pg_user_create()` (`includes/fn/user_write.php`). With "Notify User" ticked `pg_user_new_account_mail()` sends the link that sets the password: that link is never shown in a channel.
- Kind `user`: update alone, an administrator's. Missing: create.

## The welcome mail?
- `edit_contact.php` has no button that mails one contact. A kind `campaign` can be made for one `email_address`; it stays paused, and making it ready is a change of its own.
- Kind `mail_reply` answers a conversation of the mailbox, so it serves when the customer wrote first.

## Can the chain be put together today?
- The account and the group, as two changes on two records. The link, the prices, the login and the mail are missing.

Related: docs/memory/workspace/assistant-chains-census.md, docs/memory/workspace/assistant-chains-census-forms.md, docs/memory/ui/erp-contact-search-rights.md
