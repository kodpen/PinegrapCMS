---
name: company-buys-hunt
description: Bug hunt of a business buying (cart, express order, shipping label, return, ERP invoice): where the company's name and tax number got lost beside the person, and what read clean
module: shipment_labels, returns, vat_checkout
---

## Where was the company lost?
- A carrier label's recipient (`pg_shipment_label_shipment()`) held the person only: `ship_tos.company` was used when no person was named and dropped otherwise, so a parcel to an office carried a name nobody at the door may know.
- The panel's returns (Returns list, Record a Return) named the billing person without the company, where the order screen names both.
- The classic express order page's own layout (`includes/templates/express_order.php`) asks Company but had no tax number and tax office, though `express_order.php` reads both and the classic billing page asks them.
