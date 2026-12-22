---
name: installment-options-answer
description: get_installment_options (api.php, the installment boxes of custom checkout layouts, Iyzipay): the checked iyzico reply, no warnings when it fails, amounts by installment count
---

## Who calls get_installment_options?
- `check_installment()` in `frontend.src.js`, on each key press of the card number, on a checkout page whose own layout has the installment boxes (`#twoinstallment` … `#twelveinstallment`, `.installment-row`). The express order widget asks `eo_get_installments` instead.

## How is iyzico's reply read?
- `pg_payment_iyzico_installment_detail()` checks it, as for the installment table (`order-preview-step-links-and-installments.md`); `pg_payment_iyzico_installment_options()` (`includes/payments/iyzico.php`, pure) makes the answer for the browser.
- The answer always has the same 20 keys (`monthly<word>`, `total<word>`, `<word>_supported`, `<word>_inst_increase` for two, three, six, nine, twelve). A count is `'0'` past the configured limit, or when the reply failed or lacks either amount.

## What was wrong before?
- The raw reply was read by position without a check: a refused or unreachable iyzico wrote 60 PHP warnings a request (#18200).
- A reply with fewer counts was shown under the wrong ones: 1, 3 and 6 installments appeared as 2 and 3. Amounts now go by `installmentNumber`.

Tests: `tests/installment_options_answer_test.php` (the action in a fresh PHP, a stand-in HTTP client).
