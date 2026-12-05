---
name: designer-bottom-panel-console
description: Plan designer-bottom-panel, steps BP2 and BP3 in words: the Console tab's hook, rows, filter, Clear and count; the line that runs JavaScript on the canvas page, its paste question and who has it
---

## What does BP2 build? (boards P3 and P6, without the line)
- The tab "Console" beside "Styles" in the third part's head, with the count of errors in red on it.
- The hook, written as the canvas document's first script beside the motion shim (`_sdInitCanvasDoc()`), so every fresh document has it before any script of the design. What it takes and how: `designer/designer-canvas-console-capture.md`; follow it, it was measured.
- Caught: `console.error`, `warn`, `info`, `log`; an uncaught error; a refused promise nobody handles; a script, a stylesheet, a font or an `<img>` that fails to load, with its status where the browser gives one. The editor's own console and errors are never listed.
- The design's inline scripts are put on the canvas with their names (`//# sourceURL=`), so a row reads `slider.js:3`.
- A row: the level's icon (`bi-x-circle-fill` red, `bi-exclamation-triangle-fill` amber, quiet for the rest), the message in the code face wrapping inside the part, the file and line at the right, a count when the same message comes again.
- Newest at the bottom; the list stays scrolled to its end unless the user scrolled up. It keeps its last 500 rows.
- The tools row: the filter "All", "Errors", "Warnings", each with its count, and Clear (`bi-ban`, the word in its tip) at the right end.
- Empty: "No messages. What this page writes to the console, and its errors, appear here."
- When the canvas document is replaced (`_sdCanvasRealmReset()`) the list keeps its rows and gets the row "Page loaded again"; the count then counts the rows after it.
- An object in a call is shown as its JSON, cut; an Error as its name and message.
- A policy notice (`securitypolicyviolation`) is a row only when something was really blocked.

## What does BP3 build? (the line of boards P3 and P6)
- The line at the part's bottom edge, 30 px, growing with its text: the prompt `bi-chevron-right`, the placeholder "Run JavaScript on this page", the key hint "Enter" at the right.
- Enter runs what is typed on the canvas page and writes two rows: the input, and its result or its error in red. Shift + Enter makes a new line; Up and Down walk through what was typed in this visit (kept in memory only).
- A promise a line returns is awaited and its value written when it settles. A variable a line makes (`var`, `let`, `const`) stays for the next line.
- Where the page's policy forbids eval the line runs as a script element: an expression shows its value, statements run without one.
- Nothing a line does is saved: it changes the canvas page only and is gone when the page is loaded again. It makes no server call of its own.
- The first paste into the line asks once a browser, over the line: "Pasted code runs on this page as you. Paste only code you understand." with "Paste" and "Cancel"; typing is never asked.
- Who has it: a user at design level (Designer or Administrator, `pg_designer_access()`). A Manager or a User, who edits content, gets the tab, the list, the filter and Clear, without the line.

## What is tested?
- The pure parts as functions with tests (`tests/designer_*_test.php`): a row from a call's arguments, the caller's place from a stack, the repeat count, the 500 rows' cut, the counts, the history's walk.
- On the screen, on a sandbox design with a script that logs, warns, throws at once, throws in a timer and refuses a promise, and a missing `<img>`: every row with its place; an editor error does not appear; after the Animations switch the row "Page loaded again".
- The line: `document.title`, a variable kept, a syntax error, a line that throws, a promise; the paste question once; a content-level user sees no line.

Related: docs/memory/designer/designer-canvas-console-capture.md, docs/memory/designer/designer-canvas-design-assets.md, docs/memory/designer/designer-bottom-panel-drawing.md
