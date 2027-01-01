---
name: customer-cancel-parcel-closed
description: A parcel closed for pickup closes the customer's own cancel (reason parcel_ready); what counts as closed, what staff read before they cancel, what goes back to the stock
module: customer_order_cancel, pack_parcels
---

## When does a closed parcel close the customer's cancel? (#24161)
- Architect (2027-01-01): once a parcel of an order fetched from the shop is closed, as with a bought label; staff can cancel.
