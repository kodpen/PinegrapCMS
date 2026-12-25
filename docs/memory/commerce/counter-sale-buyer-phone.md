---
name: counter-sale-buyer-phone
description: Create Order keeps the picked customer's phone on the counter sale's order (Orders list finds it by number); which senders (SMS surveys, flow SMS boxes, ad platforms) leave a counter sale out
module: counter_sale
---

## Does a counter sale keep the buyer's phone?
- Yes. Completing a sale in Create Order (and `POST /orders`) writes `orders.billing_phone_number` beside the buyer's name: the picked contact's mobile, business or home phone, the first one filled, else the picked ERP account's phone where the account is open to the seller (`counter-sale-contact-rule.md`). A walk-in sale keeps none.
- Before, only the name was kept, so the Orders list did not find the sale by the customer's number.
- Sales completed earlier are not filled in afterwards.

## Is the buyer written to because of it?
- No. Architect (2026-12-24): the sale stores the phone, and a counter sale stays out of SMS surveys, of SMS a flow or a campaign starts from an order, and of the ad platforms' conversion uploads. The buyer gave the number at a till, for the sale.
- One exception. Architect (2026-12-25): a till buyer without an e-mail address is texted when a date the sale booked is changed, cancelled or put back and staff press "Notify the people who reserved", as it is a notice about their own booking (`event-changed-notice-sms.md`). It neither reads nor writes marketing consent. Reminders, surveys, flows and campaigns still leave the sale out.
- `pg_order_is_counter_sale()` (`includes/fn/counter_sale.php`) is the one test of a counter sale (`orders.type` is `local`); a new reader that sends to an order's phone asks it first.

## Which senders ask it?
- SMS and WhatsApp surveys after an order or an event ticket: `pg_feedback_record_facts()` gives no phone. The e-mail survey goes to the contact's address (`order-mails-contact-address.md`).
- The flow boxes "Send an SMS" and "Send a WhatsApp message": `ws_step_sms_person()` finds no number and the run says why.
- Marketing SMS consent: `pg_sms_checkout_order_sql()` passes counter sales over (`pg_counter_sale_left_out_sql()`), so the number written at the till is never taken for the one the customer's checkout answer was about, and İYS is not told of it.
- Ad conversions: `pg_ad_conversion_order_sendable()`; a counter sale is sent without the person only (`api/ad-conversions-counter-sales.md`).

## Where may the number show?
- The order screen, the receipt, the invoice and e-documents, exports and the customer's own order page.

Tests: `tests/counter_sale_buyer_phone_test.php`.

Related: docs/memory/commerce/counter-sale-overview.md, docs/memory/commerce/phone-customer-hunt.md, docs/memory/api/ad-conversions-counter-sales.md
