---
name: erp-firm-second-person
description: A sale staff make to a second person of a firm goes to the firm's existing customer account (one tax number, one active account); staff may open a separate one; a web order is only pointed out
---

## Which account does a sale to a firm's second person go to?
- Where staff pick the customer (Create Order, `POST /orders`), a contact with no account of its own whose card's tax number is on exactly one active customer account is sold to that account: its prices, term, discount, credit limit and balance (`pg_local_order_customer_read()`, `erp_account_match_for_contact()` in `includes/erp/account_match.php`).
- No link is written: the order keeps its contact and completion writes the account to `orders.erp_account_id`, which the invoice, the delivery note and the receipt read first. `erp_account_for_contact()` itself never matches.
- An empty number and 11111111111 match nothing. The walk-in account, passive and supplier-only accounts do not count; with two accounts of one number the sale opens its own, as before.
- The comparison is letters and digits only, upper case (an EU VAT number, a VKN, an EIN alike). A country prefix on one side only is another number.
- Before (#20267) the sale opened a second account of the same number at list prices, with no term and no limit.

## Can staff say no?
- Yes: several firms can share a number (a VAT group in Germany, the Netherlands, the United Kingdom). Create Order names the account with its term and offers "Open a separate account" (and back) to who has the ERP right without read-only (`local_sale_can_erp()`). `POST /orders` takes `separate_account` with `contact_id`; it needs `erp:write`.
- The choice needs no column. It lives in the sale's session customer (`separate`; the screen sends it again as `cart_separate` after a new sign-in). Completed, the order has `erp_account_id = 0`, so its invoice, even a later retry, opens the contact's own account.
- The matched account is read again at completion (`local_sale_account_stands()`): closed or doubled meanwhile, the sale stops once and shows the customer again.

## Who sees what?
- Without the ERP right: "The sale is billed to the firm's existing account.", no name, term, due date or figure, and no choice.
- API: `existing_account` for every key, `account` (id, title, payment_days) with `erp:read` only, in the answer and the dry run.
- An account whose own contact the seller may not open shows its title only: `commerce/counter-sale-contact-rule.md`.

## What does a web order do?
- It is never matched (a visitor may type another firm's number). The invoice step of its documents card (`erp_order_shared_number_note()`) and the account's screen (`erp_account_shared_number_html()`) name the other active accounts of the number, with links. Nothing is merged.
- The account's screen says it however the account was opened, a separate one from the counter included. A counter order's card says nothing: staff saw it as they sold.

## Where is the buyer's number read?
- Only in `erp_sale_tax_number($contact_id, $order)`, for the match, the web note and the difference between card and account ([[erp-order-tax-number-difference]]). An order that keeps its own number changes that function. The account opened from a card is filled by `erp_account_data_from_contact()`.

Related: docs/memory/erp/erp-credit-limit-and-on-account.md, docs/memory/erp/erp-account-contact-link.md. Test: `tests/erp_firm_second_person_test.php`.
