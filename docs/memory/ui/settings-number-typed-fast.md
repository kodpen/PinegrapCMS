---
name: settings-number-typed-fast
description: Settings page and dialog guard: what is typed into a masked box and left at once (Tab, a press elsewhere, Enter) is kept whole; whose a change is gets settled before the hand moves on (#20973)
---

## Why did a number typed fast come back in part?
- `settings_commerce.php` › Rewards › Goal: 2500 typed and left with Tab within about 0.1 s went back to 25 or 0 with the password manager notice, and Save stored that (#20973).
- An input mask writes the typed characters itself and cancels the key, so no `beforeinput` puts the box among the typed ones. It was the person's only while the last key's landing held, `review()` looks 120 ms after the last event, and the Tab ended the landing before that.
- The Settings dialog lost the last characters of its subscription key the same way. Its number and e-mail boxes carry the pages' masks since #21322 (`maskBoxes()` in `pgSettingsModal`), so the rule below holds for them too.

## When is a change judged now?
- Three moments, besides `review()` and the 600 ms tick, in the page guard and in `pgSettingsModal` (`backend.src.js`): before a trusted key or press claims another control, as the control loses the focus (`focusout`), and at the submit for the box the person is still in.
- `focusout` comes before the next box hears of its focus, so a manager that fills on a focus writes after the judging: a fill of the box just left is put back too. Before, it was kept when it came within that moment.
- Judging before the claim also keeps a fill from passing for the work of the next key: Tab into a filled box and Tab again at once puts it back.
- A mask tidies its box on the way out ("12." becomes 12), after the press that moved on: the control just left counts as the person's until its `focusout`.
- Whose a change is stays `pgSettingsFill.owns()` (`settings-modal-autofill-restore.md`).

## How is it tried?
- `tests/settings_drawer_autofill_test.php` runs the page guard in Node with a clock wound by hand.
- In a browser: `keyboard.press()` every 25-30 ms and Tab at once; `fill()` or a pause of 150 ms hides the fault.

Related: docs/memory/ui/settings-modal-autofill-restore.md, docs/memory/ui/whole-number-input-mask.md
