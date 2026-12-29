---
name: counter-sale-who-owes
description: The words of the counter sale (Create Order) on who owes the unpaid part with no customer picked, on cash short, on a tax number another account holds; how its customer search finds a linked account
module: local_order
---

## What does Create Order say about an unpaid sale with no customer?
- The debt goes to the walk-in account and names nobody (`local_sale_walkin_account()`), for a cashier without the cash right too. That stays; the payment card says it: "No customer is picked: what is left unpaid is written to the walk-in account and names nobody. Pick a customer to record who owes it."
- Shown while nobody is picked and "Collect later" is chosen, or a split's parts leave a rest; not for a sale of nothing or a split with no part yet. It goes when a customer is picked and comes back when they are removed (`walkinOwes()`, `refreshWalkin()` in `assets/js/add_order.js`; `#pg_sale_walkin`, drawn with the ERP on only).
- Its box is a live region that is always there, and is written only when the line comes or goes, so a screen reader says it once.
- The done card ("Walk-in sale"), the print ("Unpaid", no name) and the description of `POST /orders` (walk-in sales go to the walk-in account) agree with it.

## What is said when the cash received is short of the total?
- `pg_local_order_cash_short_text($amount, $can_split)` for the screen (`i18n.cashShort`), the server's check and the API: "Correct it or split the payment." where the sale can be split, else "Correct it to complete the sale."
- `local_sale_can_record()` decides (the ERP cash right and a till): it draws the Split payment button. Before, a cashier with the ERP off, no cash right or no till was told to split.

## What does the customer search do with a tax number that has an account?
- The last row, "Open a new account", is left out: a second account of the number would be refused (`local_sale_number_held()`, only for who may open accounts there). A text too short to be searched for as a number (`erp_tax_number_search_key()`) is a name and keeps the row.
- An account the search does not list is explained in the list: a passive one ("Set it to Active on its card, then search for it."), a supplier only ("Set it to Customer and supplier …").

## Is a firm found by the title of an account linked to a contact?
- Yes: by the title, e-mail address or phone of an active customer account, and by the tax number of any account (`local_sale_account_or_sql()`), inside the contact rule (`counter-sale-contact-rule.md`). Before (#23278) only the number was asked, so the box offered a second account of the same firm.
- One row for one customer: the contact's, which ends with "Ledger account: <title>" (`local_sale_contact_row_sub()`), left out when it is the contact's name or company. A row of its own is only for an account with no contact.
- A contact with several accounts (old data; linking refuses a second) is found by any of them; the row names the one the sale is billed to, the lowest id.
- The accounts are read once per search (materialized), about 15 ms more with 30,000 contacts and 30,000 accounts on MariaDB 10.11.
- The Contact box of Create Cart Quote (`add_cart_quote.php`) searches with the same function and names the account the same way: `ui/cart-quote-screen-layout.md`.

## What does "New account" say of a number that is taken?
- `erp_account_number_taken_text()` (`includes/erp/account_quick.php`), shared with the New account dialog of the ERP's document screens: "Search for it instead" only where that screen's search lists the account (`erp_account_number_unlisted()`), else the sentence above. The document screens list suppliers, so only a passive account is explained there.
- Among several accounts of one number (`erp_accounts_by_tax_number()`) the one that is listed is named.

Tests: `tests/counter_sale_who_owes_test.php`.

Related: docs/memory/commerce/counter-sale-overview.md, docs/memory/erp/erp-local-sale.md, docs/memory/erp/erp-firm-second-person.md, docs/memory/commerce/counter-sale-cash-and-add-quantity.md
