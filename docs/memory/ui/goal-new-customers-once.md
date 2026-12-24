---
name: goal-new-customers-once
description: My goals, New customers: a customer who orders by phone without an e-mail address and gives one later is counted once, at the first order; how the live query finds them from the span's own orders
---

## A customer orders by phone first and gives an address later: how often does New customers count them?
- Once, at their first order, by the Customers Report's rule (`commerce/customer-value-report.md`): a contact's orders without an address join the address the contact gives. Before (#19461) they were counted under the contact and again under the address.

Related: docs/memory/ui/dashboard-v2-goal-metrics.md
