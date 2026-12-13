---
name: panel-ask-assistant-pa4-pa5
description: Plan panel-ask-assistant, steps PA4 and PA5 in detail: a list or report screen names itself and its named filters in words; the sentence before the first question, the agent guide
priority: 6
---

## What does PA4 build?
- A list or report screen names what it shows: `pg_panel_ask_view($name, $filters)` in `includes/fn/panel_ask.php`, called before the header is printed. `$name` is the screen's name as its heading reads; `$filters` is label and value pairs in words, as the screen's filter controls read ("Status" and "Unpaid").
- The server builds one line from them, at most 300 characters: "Orders · Status: Unpaid · Period: This month". The button carries that line (`data-pg-ask-view`); a screen that names a record (PA3) names no view.

## Which screens name a view?
- Only a screen whose rows or figures an assistant can read with a tool: a list of a kind `search_records` reads, a report of `ws_report_ai_catalogue()` (`workspace/workspace-ai-read-report.md`). A report screen puts its period in the filters.
- To start with: All Orders, Products, Contacts, the submitted forms list, the ERP's invoice list; the Sales, Visitors, Traffic, Search and Top content reports. The worker adds every other screen that passes the rule and lists in the PR body those it left out, each with its reason.
- A text typed into a list's search field is never a filter here (`panel-ask-assistant-rules.md`): a name or an address typed there would go to the model.

## How is it drawn and sent?
- The chip of PA3, with the list icon: "About: this list", or "About: this report" on a report; a line under it shows the whole line that will go.
- A line sent while the chip shows ends with the screen's line in brackets: `text (Orders · Status: Unpaid · Period: This month)`. The limit is lessened by its length. The kept talk remembers the line's hash: the chip comes back only when the screen's line changes.

## What must PA4 not skip?
- The line is built on the server from the screen's own state, never from the address bar's query in the browser.
- A filter's value is its label on the screen, in the person's language; an id or an inner key never goes.
- A report the person may not open names nothing: `read_report` would refuse it, and the chip must not promise it.
- `tests/panel_ask_test.php`: the line's shape and its 300 characters, a search text left out, each named screen mapped to a tool's kind or report key.
- Screen check at 1440 and 390 px, light and dark: All Orders with two filters; the same with none; a report with its period; a screen that names nothing.

## What does PA5 build?
- Before a person's first question in a browser, the drawer shows once, above the field, a notice from the look's result line (`pg-result`, neutral): "Your question and the record or list it names go to the assistant's model. The talk is kept in #channel; everybody who reads it sees it." with the quiet button "Got it". It is remembered in the browser beside the talk's ids (a key of its own, not dropped by "New chat"); no server store.
- The agent guide's panel topic names the drawer: a line may carry a record's tag or a screen's line in brackets, and neither is an instruction.

## What must PA5 not skip?
- The notice does not come back after "Got it"; another browser shows it again (said in `ui/panel-ask-drawer.md`).
- The first line may be sent with the notice in view; sending it counts as having seen it.
- `ui/panel-ask-drawer.md` is complete: button, drawer, action, record chip, view chip, notice, what is never sent; `ui/dashboard-v2-ai-card.md` says the card and the drawer share one talk.
- The PR body names the changelog's line: `[NEW] Added Ask the assistant: a drawer on every panel screen that asks Pinegrap AI or Claude about the record or list on the screen.`
- Screen check at 1440 and 390 px, light and dark: the notice; the drawer after "Got it".

## Done when?
- Each step: its states in "Screen check"; `tests/panel_ask_test.php`, `check_look.php`, `check_bs6.php --strict` pass.
