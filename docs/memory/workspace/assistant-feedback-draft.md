---
name: assistant-feedback-draft
description: "Feedback to Kodpen": draft_feedback puts an editable Send feedback draft under an answer of a person's talk; only the person's press sends it, through feedback_send
module: vendor_feedback
---

## What is it?
- `draft_feedback` (`includes/workspace/ai_feedback.php`) keeps a draft in the request's work file (`feedback`: text, by, state, at; no table or column); its card stands under the answer. Built in #18078.
- The tool sends nothing. The card's "Send feedback" posts the panel action `feedback_send` with what the field then holds, the one road to api.kodpen.com (`platform/send-feedback.md`): its token, switch, limits and answers hold here too.
- Claude's half is `POST /workspace/claude/requests/{id}/feedback` (`ws_api_claude_feedback()` in `api_claude_talk.php`), inside the person's talk with Claude only. The draft's first line is "Pinegrap AI:" or "Claude:", put there by `ws_ai_feedback_text()`.

## When is a draft refused?
- Outside the person's own talk (`ws_ai_own_plans_talk()`; a channel, a page's or a task's request): the assistant names the way, account menu › Help & Support › Feedback.
- Where `pg_vendor_feedback_shown()` is false (private label, demo): the tool, its prompt rule and the card are not there.
- `pg_problem_report_leaks()` finds something, before it is kept and again before the card is drawn; over 2,000 characters with its first line; a second one for the same answer.
- The same fault as a card dismissed since the talk's last New conversation: 0.6 of the words of four letters or more are common (`ws_ai_feedback_same()`). `asked_again` lets it through when the person asks for it themselves.
- The scan knows addresses, hosts, paths and IPs, not a customer's name or an order: those are kept out by the tool's description and by the person, who reads the text before sending.

## How does the card work?
- `assets/js/pg_assistant_feedback.js` (`pgAssistantFeedback.card(data, post)`, called by `under()` of `pg_assistant_cards.js`): text field with its count, "Include this site's address" (off), the window's own meta line (`pg_vendor_feedback_sent_with()`), "Send feedback", "Dismiss".
- A talk redraws while an answer is written: text, switch, error and caret are kept by the card's id.
- The decision is kept with `assistant_talk_decide`, `change_id` `feedback:<request id>`, `sent` or `dismiss`; the card then reads "Sent · 15:24" or "Dismissed", and later turns are told so. A refused or failed send leaves the text and shows the sentence in red.
- "Add an e-mail for an answer" opens the Send feedback window with the text filled in; on success the window sends the event `pg:feedback-sent` and the card turns to "Sent".

## How is it tested without sending?
- `tests/assistant_feedback_draft_test.php` runs the script in Node with a stub `post`. In a browser answer every POST holding `feedback_send` from the test (Playwright `route.fulfill`).
