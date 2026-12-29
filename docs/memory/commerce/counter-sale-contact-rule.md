---
name: counter-sale-contact-rule
description: A counter sale is billed to a contact its maker may open: the one rule, the doors that ask it, the answer outside it, what an account shows, a customer who leaves the cart
module: local_order
---

## Which contacts may a counter sale be made to?
- Roles 0-2 every contact; the user role (3) the contacts of the contact groups given to the person: `pg_local_order_contact_scope_sql()` / `pg_local_order_contact_open()` over `pg_contact_owner_sql()`. For `POST /orders` the person is the application's owner.
- An ERP account linked to a contact follows that contact; an account with no contact is open to who sells.

## Which doors ask the contact rule?
- `pg_local_order_customer($user, …)` answers every pick: `set_customer`, `set_separate`, the customer a new session takes back from the page (`local_sale_resume()`), `POST /orders`. Asks the contact rule.
- The Customer box's search (`request=search_customers`). Asks the contact rule.
- Two contacts of the box that read the same end with "Member ID: …" or `#` and the contact's number (`pg_local_order_customer_rows_told()`).
- A customer already in the cart: `local_sale_check_customer()`, on the page, on `request=state` and before every action. Asks the contact rule.
- A customer made on the spot is an account with no contact; Recent sales picks nobody. Recent sales and the Orders list follow the order right.
- A new door calls `pg_local_order_customer()`; `pg_local_order_customer_read()` is for a contact already asked about.

## What is answered outside it?
- What an id that is not there gets: "That customer could not be found." (API 422 on `contact_id` or `account_id`).

## What does the account of a tax number show?
- A contact with no account is billed to the one active account of its tax number, whoever that account's contact is (`erp/erp-firm-second-person.md`). `pg_local_order_account_open()` says whether the account's own contact is in the rule. If not, its title alone is shown: no term, due date, kind of e-document, balance card or missing fields; the credit limit's text gives no figure; the API's `payment_days` is null; the order takes no phone from it.

## What if the customer leaves the rule while the cart stands?
- The cart lets go of them, and of a tax exemption switched on for them, and the box shows Walk-in sale. `local_sale_customer_left` in the session makes the next completion stop once (`local_sale_account_stands()`): "The account this sale is billed to changed meanwhile. Check the customer and complete the sale again." Picking or removing a customer clears it.
- A customer the page still names after a new sign-in who is not found is said the same way.

PR #20392. Test: `tests/counter_sale_contact_rule_test.php`. Related: docs/memory/api/api-user-role-rows.md, docs/memory/commerce/cart-quotes-hunt.md, docs/memory/commerce/counter-sale-cart-session.md
