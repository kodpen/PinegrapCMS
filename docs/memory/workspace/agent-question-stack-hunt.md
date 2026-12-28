---
name: agent-question-stack-hunt
description: Bug hunt of the stack of agent question cards, the answer's line, the channel bar's tabs and chips and the news pill (2026-12-28): what was fixed, read clean and left
---

## What was fixed?
- An answer went to other words than its giver read. An agent may edit its question until it is answered and an option keeps its id, so a press on a card drawn earlier (a page asleep, the seconds before a look) recorded "Yes" for the opposite question, for good.
- Now `ws_polls_map()` gives an agent question's `words_mark` (`ws_agent_question_words_mark()`: text, several answers, option labels and descriptions), the box and the stack send it back, and `ws_poll_vote()` refuses another one before it settles: "The question was changed meanwhile. Read it again before you answer." The API names no mark and is not asked.
- `ws_poll_edit()` stamped the message before it wrote the options: a look in between kept the old options until a reload. It touches the message once more after them, later than the first stamp in the same second too, which moves the stack's stamp as well.
- Words half written were lost when another question left in the same look, on a refusal and on the next answer: the channel has one amber line. `noteQuestions(note, closed)` now keeps the words held, each question's on its own line, until the reader takes or closes them; the assistant's talk had this alone and now shares it.
- Words were lost without a word when their question was answered or taken back while the reader was in another channel. The draft knows its channel and item; `questionsOpened()` tells it when the channel opens. Not where the stack holds only a part of what waits: the question may be past it.
- The first question to come, or one reworded in place, took a press meant for the conversation as its answer: only a changed front was quiet for 400 ms. `questionIsNew()`.
- Who answered second read "The poll is closed."; `ws_poll_vote_state()` now says "The question was already answered.".

## What was read or tried and is clean?
- Two answers at once (`closed_at = 0` in the write), an answer against a take back, the line and its deletion with the question, who may answer, the API's and MCP's answer, the export's line.
- On a sandbox: 31 questions, a question with a table, code and 1,400 letters, long options, 1440, 1024 and 390 px, 720 x 450 (200 % zoom), dark, Turkish; the pager and the figure keys; the pill at 390 and 1440 px, gone after Go.

## What was left?
- The tabs' arrow keys and their scroll to the chosen tab know no right-to-left: the panel has no such language. They need it with the first one.
- At 1024 x 768 a long question beside long options shows about two lines and scrolls: the rule of half the conversation's height.

- Not looked at: the answer's line in the digest and in search, a screen reader's own voice (the texts said were read in the code), an agent removed while its question waits.

## How is it tested?
- `tests/workspace_agent_question_test.php`, `tests/workspace_question_cards_test.php` (node: `workspace_question_cards_test_run()` runs the stack's methods without a page).

Related: docs/memory/workspace/agent-question-stack-cards.md, docs/memory/workspace/agent-question-stack-server.md, docs/memory/workspace/agent-questions.md
