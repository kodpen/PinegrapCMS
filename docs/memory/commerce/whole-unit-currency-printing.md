---
name: whole-unit-currency-printing
description: How an amount in a currency without a smaller unit (JPY, KRW, CLP, ISK, VND, XOF) is printed on the site, in the panel, the ERP and e-mails: ¥3,300, not ¥3,300.00; a stored fraction is still shown
module: order_currency, ecommerce
---

## How many decimals does an amount print with?
- `pg_money_decimals($amount, $code)` (`includes/fn/order_currency.php`, pure) answers: none for a whole amount in a currency without decimals (`pg_currency_decimals()`, the only list of them), two for anything else.
- An amount stored with a fraction in such a currency (an older order, a price typed as 19.99) prints it: ¥19.99. A figure that was charged is never hidden behind a rounded one.
- A currency with three decimals (KWD, BHD, TND, JOD, OMR) is stored in hundredths and prints two decimals, as before.
- A shop in euros, dollars or lira prints exactly what it printed before.
