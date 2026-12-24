---
name: erp-firm-second-person
description: A sale staff make to a second person of a firm goes to the firm's existing customer account (one tax number, one active account); staff may open a separate one; a web order is only pointed out
---

## Which account does a sale to a firm's second person go to?
- Where staff pick the customer (Create Order, `POST /orders`), a contact with no account of its own whose card's tax number is on exactly one active customer account is sold to that account: its prices, term, discount, credit limit and balance.
- No link is written: the order keeps its contact, `orders.erp_account_id` names the account.
- An empty number and 11111111111 match nothing; two accounts of one number stay as before.
