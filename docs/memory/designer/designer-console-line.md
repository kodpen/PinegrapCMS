---
name: designer-console-line
description: Page Design Studio bottom panel, the Console's line (BP3): JavaScript run on the canvas page, the result rows, the history, the first paste's question, who has it
---

## Where does the line stand?
- At the Console part's bottom edge (`#sd-console-line`), 30 px and growing with its text up to 140 px: the prompt `bi-chevron-right`, the placeholder "Run JavaScript on this page", the key hint "Enter". Shown only while the Console tab is open, like the list. Since #13834.
- Its rules are in `assets/css/style_designer_console.css` beside the list's.

## Who has it?
- A user at design level: `_sdConsoleLineAllowed(_design.access)` is true only for `'full'` (`pg_designer_access()`: Designer or Administrator). A Manager or a User (`'content'`) and anything unexpected get the list, the filter and Clear without the line (`_sdConsoleLineSync()`, called on every draw).
- No server call is involved: the line runs in the user's own browser on the canvas page, which the designer may already script.

## How does a line run?
- Enter runs it (`_sdConsoleRun()`); Shift + Enter makes a new line. The assistant's lines run through it too, marked (`designer-console-assistant.md`). Two rows: the input (`level: 'input'`, `bi-chevron-right`) and its value (`'result'`, `bi-arrow-return-left`, green) or its error (`'error'`, red, "Uncaught ReferenceError: …").
- It runs with the canvas window's own `eval`. Top-level `let` and `const` are written as `var` first (`_sdConsoleTopDecl()`: strings, comments and bracketed code untouched), so a variable stays for the next line; the window's eval drops a `let`.
- A returned promise (anything with a `then`) is awaited: its value is written when it settles, a refusal as "Uncaught (in promise): …".
- Under a policy without `'unsafe-eval'` (`EvalError` naming the policy) it runs as a script element (`_sdConsoleRunScript()`): first as an expression whose value comes back through `window.__pgConsoleRet`, the hook muted (`__pgConsoleMute`) so a text that is no expression leaves no row; else as statements without a value, their errors arriving through the hook.
- A value's text (`_sdConsoleValueText()`): a string in quotes with its escapes, a BigInt with `n`, a symbol as `Symbol(k)`, the rest as a console call writes it.
- Input and result rows never fold into a repeat count and are no messages in the counts; a line's error counts as an error.

## What is kept?
- Nothing a line does is saved: it changes the canvas page only, gone when the page is loaded again ("Page loaded again").
- Up on the first line and Down on the last walk what was typed in this visit (`_sdConsoleHistoryPush()`, `_sdConsoleHistoryWalk()`): memory only, the last 100 lines, no empty line, no line twice in a row; walking past the newest gives back the draft.

## What does the first paste ask?
- The first paste into the line, once a browser, shows over it: "Pasted code runs on this page as you. Paste only code you understand." with "Paste" and "Cancel" (`#sd-console-ask`). Paste inserts the text and keeps `pinegrap_designer_console_paste` = `1` in `localStorage`; Cancel or Escape drops it and asks again next time. Typing is never asked.

## What is tested?
- `tests/designer_console_test.php`: who has the line, the history's limits, order and walk, each value kind's text, the top-level declarations (a `let` kept through two indirect evals), the line's rows in the counts, the hook muted.

Related: docs/memory/designer/designer-console-list.md, docs/memory/designer/designer-canvas-console-capture.md
