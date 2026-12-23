---
name: carrier-label-recipient-company
description: How each carrier label (Shippo, Sendcloud, Basit Kargo, Aras, Geliver, Kargonomi) names the company beside the person, the length each takes, when it is left out, returns; #18675
module: carrier_labels, shipment_labels
---

## How does each carrier label name the company?
- The shipment's recipient carries `name` (the person) and `company` (`pg_shipment_label_shipment()`). A carrier with a company field gets it there; one with a single name field gets "Person - Company" from `pg_label_recipient_name()`, the person first. No driver builds its own.
- Symptom fixed (#18675): Shippo, Basit Kargo and Aras sent the person only, so a parcel to an office named nobody its front desk knows.

| Driver | Field | Longest sent | Where the length comes from |
|---|---|---|---|
| Shippo | `address_to.company` | 35 | Shippo takes 100, but its reference gives FedEx at most 35; the rate, so the carrier, is picked after the address is sent |
| Sendcloud | `company_name` | 75 | its reference |
| Basit Kargo | `client.name` | 255 | its reference says 255 for a customer record, made from the order's recipient; for the order's name it states only the least, 3 |
| Aras | `ReceiverName` | 100 | not published: the WSDL names no length. The driver's own limit, and a longer person's name goes whole |
| Geliver | `recipientAddress.name` | 255 | the driver's own limit |
| Kargonomi | `buyer_name` | 255 | the driver's own limit |

## When is the company left out?
- When it is empty, when nobody is named (the company is then the `name`), and when it is the person's name again, whatever the case of its letters. `pg_shipment_label_shipment()` empties `company` in all three, so every driver follows.

## What does a return label carry?
- The same recipient: Shippo swaps the two addresses itself (`extra.is_return`), Basit Kargo takes the customer as `client` of an INCOMING order. Aras makes no return labels.

## What is unverified?
- No live call was made: how each carrier prints a long "Person - Company" on its label.

Tests: `tests/carrier_label_recipient_company_test.php`.
