---
name: iyzico-one-name
description: People read "iyzico" everywhere (gateway list, Site Log, receipts, order screens); "Iyzipay" and "Pay With Iyzico" stay only as stored values, keys, classes and API values
module: payments, payment_provider
---

## Which name do people read?
- "iyzico", the company's own way of writing it, also at the start of a sentence. The quick button is "Pay with iyzico".
- The screens said "Iyzipay" (the payment gateway list, the Site Log) where Connections said "iyzico", so one service read as two.

## What stays "Iyzipay" or "Pay With Iyzico"?
- What is stored or sent: `config.ecommerce_payment_gateway` = `Iyzipay`, `orders.payment_method` = `Pay With Iyzico`, column, constant and table names, the SDK's classes, the API's values, iyzico's own addresses (`*.iyzipay.com`).
- A Site Log line already written keeps its words: `pg_log_lang()` stores the finished text.
