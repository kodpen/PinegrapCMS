---
name: assistant-done-claim
description: When Pinegrap AI's answer is refused as a claim of a change it never made (ws_ai_claims_done()): what the request asked for decides; what a refusal tells the model
---

## When is an answer refused as a claim of its own work?
- Only when no change stands under it and the request may have asked for one. `ws_ai_done_asked()` in `includes/workspace/ai_done_claim.php` reads the request, a sentence at a time: `change`, `read` (a question, "show me", "listele") or `open` (neither: "Evet", "fiyat 120 olsun").
- `read`: never refused, whatever words the answer has. "Durumu tamamlandı", "25 Aralık'ta oluşturuldu" tell a record, and were refused before (#21772).
- `change`, or a proposal made or refused in this request: every word of the list refuses, but a state told as one ("Durumu tamamlandı") when the request did not ask for that state.
- `open`: the same, and a sentence with a day or an hour, or a record's number beside its state, tells a record.
- The assistant's own act ("güncelledim", "I have changed") is never read as a record's.
- Every other verb is recognised only as the assistant's own act (`ws_ai_done_own_told()`): "I have taken it off sale", "iptal ettim". Before, "I have cancelled the order" passed above a card that still waited (#21909). The passive ("has been cancelled", "iptal edildi") and "we shipped" also tell a record, so they pass.
- Two answers are fields, not words: `ws_keeper_second_start()` (the check) and `ws_keeper_try_start()` (the writer's second try) set `answer_is_data` and the rule leaves them alone; "removed" in one sent it back (#23874). Set nowhere else.

## A new action of a change kind: what must be added?
- Its words in `ws_ai_done_acts()` (action => English, Turkish) and its line in `workspace_ai_done_claim_acts()` of the test, which fails without them. A new verb of `update` is seen by no test: add it by hand.

## What does `ws_ai_done_own_told()` leave alone?
- A question, a condition ("once I have …"), quoted or reported words, what the person applied ("after you pressed Apply", "onayınızla"), and a sentence naming the proposal, its card or the answer ("I have put it on a card below").
- A note: `add_task_note` writes at once and leaves no trace in the state. "Notu ekledim" is still refused by the older list.

## What is not caught?
- "Fiyatı değiştirdin mi?" answered "Evet, değiştirdim" with nothing done: a question is `read`. Refusing it needs to know whether the person applied a card earlier in the talk, which the state does not hold.
- "I prepared a flow draft" with no draft: true when the draft stands in an earlier answer of the talk, when its text is in the words, or when `draft_post` or `draft_feedback` made it, and the state does not tell these apart. So "hazırladım" and "taslak" stay out; a refused `propose_flow` is caught by the held answer and by the count (`workspace-ai-turn-calls.md`).
- A state's name comes from the language files (`ws_ai_done_states()`), once a request (the whole Turkish file is read, about 60 ms without opcache), by its stem: the panel says "Tamamlanmış", a model writes "tamamlandı".

## Why is the request read, and not more words of the answer?
- "Sipariş oluşturuldu" is true of a record and false of the assistant's work in the same words; only what was asked tells them apart. The request's own list may be short: a sentence that is neither a question nor a read stays `open`, which still refuses.

## What does a refused answer tell the model?
- What to mend, and `ws_ai_refused_told()`: the person saw nothing of it, so the next answer never speaks of a previous one. Every refusal of `ws_ai_finish_answer()` and every answer `ws_ai_step()` holds back ends with it.
- A model is told once (`done_nudged`); the second answer goes out as it is.

## Tests?
- `tests/workspace_ai_done_claim_test.php`: tables of requests and answers in Turkish and English, both ways.

Related: assistant-answer-counts.md, workspace-ai-read-site-orders.md
