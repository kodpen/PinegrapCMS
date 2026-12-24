---
name: erp-home-figures-whole-units
description: The home-currency figures of an ERP document in a foreign currency count in the home currency's smallest unit: total first, VAT per rate, net the rest; which step an older document keeps
module: order_currency
---

## In which unit do the home figures of a foreign document count?
- In the home currency's smallest unit: whole yen, won or Chilean peso; hundredths for every other currency, Kuwaiti dinar included. A document in the home currency is never converted.
- The anchor is the home total: the document's total at its rate, rounded once. Nothing else is rounded towards it.
- VAT is worked out per rate, each rate's VAT rounded to the unit. The net is the total less the VAT; shown per rate, the largest net takes the rest.
- Per rate and not per line: Japan's qualified invoice allows one rounding per rate per invoice.

## What does a document booked in hundredths before keep?
- Its fractions, to its end: nothing booked is written again, and no path posts the fraction as an exchange difference.
