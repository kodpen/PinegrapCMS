---
name: workspace-quick-edit-drawer
description: The "Fields" section of the record drawer (openRecord, quickEditSection in workspace.js): glance line, short list, inputs from saValueInput(), what a save sends, stale line, decision tick
---

## Where is it drawn?
- `openRecord()` in workspace.js (PR #526) loads `ws_record_fields` beside `ws_record_refs` and draws a "Fields" section first: a glance line (the first short-list values) and an "Edit fields" toggle; the chip menu's "Edit fields" opens it out (`openRecord(type, id, label, {edit: true})`, offered for the kinds in `BOOT.quick_edit`). The short list (`ws_quick_edit_short_list()`, server side) comes first, the rest behind "More fields"; a field without a column (an order's reason) shows only while `status` is `cancelled`. Inputs come from `saValueInput()`, which also knows decimal, lines, keywords, datetime and e-mail, puts the catalogue's limits on the input, and draws a `long` field of at most 255 characters as one line (below). A save sends only the fields whose value changed (`quickEditChanged()` compares in each kind's own way), with `from` for them; on `stale` the status line offers "Load it again". On the channel screen a "Keep it in this channel as a decision" tick is on by default.

## How is an input built?
- `saValueInput(meta, value)`: enum → select with the catalogue's labels, bool → yes/no select.
- lines → textarea one per line, long → textarea (one line when the limit is 255 or less and the value holds no line break, which a one-line input drops: `workspace-change-text-limits.md`; a text value with one gets a textarea too).
- decimal/int/money → a text box with a figures keyboard, read by `typedNumber()` (money typed in units, read in minor units), date → date, datetime → datetime-local (the record's "YYYY-MM-DD HH:MM:SS" shown as "YYYY-MM-DDTHH:MM", sent back with the T the server accepts).
- email → email, keywords → text with a comma hint. `limit` sets `maxLength`; a figure out of range is refused by the server. `input.read()` gives the value in the shape the server types.

## How is a typed figure read?
- `typedNumber()` (pure): comma or point is the decimal mark, the other groups thousands. A lone mark with three digits after it groups them in an amount or a whole number (`1.250` is 1250), as `/price` reads it; in a measure it is the decimal mark (`0,125`).
- Never a number box: in a browser whose language writes a point it drops the comma, so a price typed `12,50` was saved as 1250.00, and `1.250` in a stock as 1.
- A box that cannot be read (`12,5,0`, a half typed date: `input.unread()`) stops the save in both forms with "{var:1} cannot be read as it is typed." and takes the focus (`unreadField()`). It used to read as empty: a tax rate or an offer's end was emptied.

## What does a save send?
- `fields`: only the changed ones (`quickEditChanged()`: lines and keywords compared as trimmed lists, decimals as numbers, datetimes to the minute, texts with line endings folded); `from`: the originals of those fields; `channel_id` and `decision` on the channel screen. The answer's `lines` are what the toast and the decision say; after a save the drawer reloads itself (`reopen`).
- What the writer has to say beside the change (`ws_change_write()`'s `notice`: where a cancelled order's units went, cancelled dates that take place again) comes back as `warnings`, a sentence a line (`ws_change_notice_lines()`): over the reloaded drawer's form (`quickEditSaid()`), and as toasts after `/tracking`, `/price` and `/stock`, each sentence by the person's own right; no decision holds it ([[workspace-change-said-by-right]]). A save once said only that it was saved (#20263).
- Errors: `stale` → the status line with "Load it again"; a refused value → the server's sentence on the status line; `code: rights` on load → no section at all; `rule` or `gone` → the section with the reason and no form.

Related: docs/memory/workspace/workspace-quick-edit-empty-dates.md
