---
name: order-pages-query-count
description: How many queries the express order (designed, classic) and the cart make with 1 and with 40 lines, what is read once a request, and what stays
---

## How many queries does an order page make?
- The express order and the cart read what all lines share once a request and the lines' own rows in one query. The count does not grow with the lines beyond that.
