---
name: task-fields-on-cards-look
description: Plan task-fields-on-cards, how each part is put together: a field's badge by type, the row on list lines and the task card message, the window, the filter, a column's add line
---

## What is a badge?
- One badge a field marked "On the card" that holds a value on this task, in the order of the window "Task fields". A field with no value and an unticked checkbox draw nothing.
- The badges stand in a row that wraps, under the labels and above the card's last line (due chip, steps, counts, faces). None is hidden: no limit, no "+n".
- A badge is a quiet outline with no fill, so it is told from a label, which keeps its filled tone chip. It has the label chips' height and 12 px text: the field's name in quiet text, then the value in the card's ink, medium weight.
- The name is never cut: when a badge is wider than the card the value gives way with an ellipsis, and a badge too wide for the rest of a row moves whole to the next.
- Its title and its accessible name are "name: value". A badge is not a button: a press on it opens the task, as a press on the card does.
- The look is copied from the nearest chip of the Design examples screen (`design_examples.php`); the PR names which. No colour is written as a number.

## How does each type read?
- Text: up to 32 characters, then an ellipsis; the title holds all of it.
- Number and money: as the site writes figures; money with its currency.
- Date: as the site writes a date, with the time when the field keeps one. A field's date has no late tone: only the task's due chip tells lateness.
- Status: the choice's tone dot, then its name.
- Person: the 16 px face, then the first name; a person who left is drawn as the people picker draws one.
- Checkbox: a check, then the field's name alone, only when ticked.

## Where does the row stand outside a board card?
- A list line (My Tasks' List, the Board tab's List, the Tasks tab, a record's window): after the label chips on the line that holds them; it wraps under them when the line is full.
- The task card message in a conversation: after its label chips, drawn by the server with the same parts.
- Both boards draw one card (`taskCard()`).

## What does the window "Task fields" say?
- The column "On the card" keeps a switch a field; every switch saves. The foot keeps "Add a field"; the count by the title reads up to 50; the sentence about two fields is gone.
- A change shows at once on what is open behind the window.

## How do the Board's filters offer a field?
- After the label filter, one control "Field": it lists the channel's status, checkbox and person fields by name; choosing one opens its values (a status's choices with their dots, "Ticked" / "Not ticked", the people and "Nobody"). One field at a time.
- The chosen value shows in the control as "name: value" and is cleared with the other filters. A channel with no such field draws no control.

## How does a column take a new task? (TC7)
- The foot button "New task in this column" becomes My Tasks' add line (`workspace/workspace-my-tasks-add-line.md`), "Add a task…", in every column that had the button.
- Enter makes the task with what the column stands for, as the button's drawer would, and keeps the line for the next title. Tab, or the icon button at the line's end, opens "New task" with the title.
- A refusal stands under the field in the server's words; the "+" in the column's head still opens "New task".

## What is opened on a sandbox?
- A channel with twelve fields of all seven types, all marked "On the card"; tasks with none, one, five and twelve values; a text of 200 characters; a field and a status with long names.
- The channel's Board, My Tasks' Board and List, the Board tab's List, the task card message; dark and light; a phone's width.
- A card dragged and moved by the keyboard: the badges follow it and take no focus stop.

Related: docs/memory/plans/task-fields-on-cards.md, docs/memory/workspace/workspace-task-fields-screens.md, docs/memory/workspace/workspace-channel-board-look.md
