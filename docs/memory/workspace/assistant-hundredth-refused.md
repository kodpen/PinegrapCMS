---
name: assistant-hundredth-refused
description: A proposed amount that is a hundredth of the sum the person wrote (400 for "400 TL", 31 for "fiyatı 31 yap") is refused: what counts as a sum, what passes, one currency, a job
module: order_currency
---

## What is refused?
- An amount whose hundredfold is a sum of the person's line, while the amount itself is nowhere in it. The refusal names the value: `the person wrote "400 TL" … send 40000`. A flow's condition takes whole units and is told `send 400`, a "Change a record" box hundredths and is told `send 40000` (#22401: "400 TL" became $0.08 in a drafted flow).
- `ws_change_currency_slip()`, asked by `ws_change_currency_unsaid()` for every door of `assistant-card-currency.md`. Before, 31 for "31 dolar" was a card of $0.31, and a flow's box at "Applies" wrote it at once (#22318, #22350).

## In which shops?
- In all with a currency. With one currency only this is held; the questions about currencies are not asked, and nothing is converted.

## Which figure counts as a sum?
- One with a currency's word, code or sign, in that currency.
- One without, where a price word (fiyat, tutar, ücret, bedel, price, cost, amount, fee) leads to it in the same clause: "fiyatı 31 yap", "price: 31", "set the price of the mug to 31". `ws_change_currency_plain()` holds the rule.
- Never a record's tag or number, a code (PG-400), a date, a time, a percentage, or a figure that counts something ("400 adet", "the price of 400 mugs").

## What passes although a hundredfold stands in the line?
- The line holds the small figure too, in any form: "4 TL", "0,31", "31 sent", "400 dolarlık ürünü 4 yap", in words ("dört lira").
- 1 or 99 per cent, or a total over 100 pieces: the hundredth is what was asked.
- The person's sum is set by another amount of the same change, or of the same box of a flow: the small one came along from the record.
- An amount the call says is in another currency than the figure's.

## When is a word a figure ("on", "one", "six")?
- A word that is a number in one language and something else in another counts only where the words around it make it one. "to 400 TL on 5 January" holds no ten: the taken sum leaves a mark, so the words on its two sides never meet. Before, the check gave up there and a flow was drafted at $0.08 (#22649).

## Can a rightful amount still be refused?
- Only when it comes from a file or a record and happens to be an exact hundredth of a sum in the line. The refusal says to ask; a line that holds the smaller sum passes.

## What is not caught?
- A bare figure with no price word before it ("31 olsun", "sell it for 31", "make it 31"), and a sum named only in an earlier line ("evet").
- A sum that is wrong by another factor (a hundred times in a condition is: [[assistant-hundredfold-refused]]), and a wrong one beside the right one in the same change or box.

## What is a flow's job held against?
- Its instruction as filled (`$state['request']`, `ws_assist_start()`), and the answer or reply it goes on from (`note_text` of its request).
- An outside agent's changes as well, a trial's and a rehearsal's too: `ws_change_currency_job_refusal()`, asked by `ws_assist_api_changes_propose()` (422) and `ws_assist_mcp_store()` (the answer's changes are left out and the job's log has a refused line).

Tests: `test_change_currency_hundredth*` in `tests/workspace_change_currency_test.php`, `test_draft_currency_hundredth`. No real model was asked.

Related: docs/memory/workspace/assistant-hundredfold-refused.md, docs/memory/workspace/assistant-card-currency.md, docs/memory/workspace/assistant-money-told.md
