---
name: erp-till-period
description: Edit Till reads the Cash Book for a period: "from" and "to" days, the balance brought forward, the balance at the end, the printed sheet, how the range is kept over a receipt or an expense and back
---

## How is a till's Cash Book read for a period?
- ERP > Cash and Bank > a till: Start and End over the Cash Book, then Show; Whole book takes the range off. With no range the book opens with its latest movements (below).
- With a range the first line is "Balance brought forward" (the opening figure plus every movement before the first day) and the last is "Closing Balance" (the balance at the end of the last day), both in the till's own currency. A line's running balance is the same with and without the range.
- Before, a year's inspection or one month's reconciliation meant scrolling the whole book.

## How much of a book without a range is shown?
- The latest 200 movements (`ERP_TILL_BOOK_ROWS`), after a "Balance carried forward" line. Over the table "Show older" brings five times as many and the link beside it the rest (`assets/js/erp_till_book.js`; without scripts the `movements` address does it). A book of 200 or fewer, and any period, is whole.
- The till's Balance, Movements and the closing balance are of the whole book, and a line's running balance is the same in every part (`erp_till_book_carried()`).
- Paper is whole: the script reads all movements before the print dialog opens.
- Why: a till of 3,164 movements was a page of 1.7 MB; it is 0.27 MB.

## How are the two days read?
- By the reader of the ERP reports, `erp_profit_period()`, a day at a time: `erp_till_book_period()` in `includes/erp/till_form.php`. A day at a time because a pair is capped at two years there, for reports that read every line; a book has no such cap.
- Two days the wrong way round are swapped. An empty Start is the first movement's day; an empty End is today, or the last movement's day when that is later. Both empty is no range.
- A day that is no date shows "Please enter a valid date." and the book without a range.

## What follows the range, and what does not?
- The card's heading, the printed heading, its Period (the days asked for, not those of the first and last movement) and its Balance (the closing one).
- The till's own Balance and Movements in the status column stay those of the whole till, and so do Delete, the locked currency and the period lock's note on the opening figure: they ask whether the till has any movement, not whether the period has one.

## How is the range kept?
- In the address (`from`, `to`). A receipt's and an expense's link carries `send_to`, which `erp_receipt.php` hands on after a cancel or an allocation, so the way back opens the same period. A refused Save on Edit Till keeps it too.
- It is not kept in the session: a till opened from Cash and Bank shows no period.

Tests: `tests/erp_till_period_test.php`, `tests/erp_slow_reads_cut_test.php`.

Related: docs/memory/erp/erp-statement-on-paper.md, docs/memory/erp/erp-till-opening-lock.md, docs/memory/ui/pg-datepicker.md
