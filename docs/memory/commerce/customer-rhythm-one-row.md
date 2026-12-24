---
name: customer-rhythm-one-row
description: Customer rhythm: a customer who orders without an e-mail address and gives one later has one row; how two old rows come together, what a move is that night, who reads the joined row
module: customer_rhythm_pass, customer_rhythm_report, customer_values
---

## A customer rings first and gives an address later: how many rows?
- One, by the Customers Report's rule (`customer-value-one-customer.md`): the contact's orders without an address join the address the contact gives; a later one without an address joins the address given last. Before (#19460), interval, stage and the products due came from half of the orders, and the older half could read Lost while the customer still bought.
- The rule is one function, `pg_customer_value_place()`: the report's walk, the rhythm pass and the products due all call it.
