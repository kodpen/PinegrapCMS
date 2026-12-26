---
name: number-box-paste
description: What a paste does in a panel box with a number mask (decimal, integer, currency): what is selected is replaced, how the figure is read, what leaves the box as it was (#21322)
---

## What does a paste do in a masked number box?
- Money boxes (`currency`): the pasted figure takes the place of the whole figure ([[typed-price-one-reading]]).
- Rate and whole-number boxes (`decimal`, `integer`): as a box without a mask does it. The figure takes the place of what is selected, or goes in where the cursor stands: 5 over the 3 of 30 is 50, 5 at its end 305. An empty box and a lone 0 are replaced.
- E-mail and key code boxes keep the library's own paste, which is right there.

## What was the fault?
- Inputmask types a pasted text into a numeric box digit by digit and leaves the old ones: 365 pasted over a selected 30 gave 303653, 8,25 gave 308.25, and Save stored it (#21322).

## How is the pasted figure read?
- `pgNumberPaste.figure()` (`backend.src.js`), the same on every panel language: spaces, a currency sign or code, `%` and one unit word are passed over; thousands may stand grouped by `.`, `,`, a space or an apostrophe.
- A mark that stands once is the decimal point: `8,25` and `8.25` are 8.25, and `1.000` in a rate box is 1.000. In a whole-number box `1.000` and `1,000` are a thousand.

## What leaves the box as it was?
- A text that is no figure (abc, a date, a range), a fraction other than zeros in a whole-number box, a minus where the box takes none, a result past `data-inputmask-min` / `-max`, whole digits past `maxlength`, and a result that is no figure (a second decimal point).
- Decimals past `maxlength` are cut, whole digits never: 7.123456 in a box of six is 7.1234.

## Which pastes reach it?
- Ctrl+V and the browser's menu raise the same `paste` event, tried in Chromium. A phone keyboard that inserts text without that event was right before and is untouched; a real phone was not tried.
- The listener stops the event, so the settings guard does not hear it: the box is the person's by the key or press that landed on it ([[settings-modal-autofill-restore]]).
- `tests/number_box_paste_test.php` runs both functions in Node.
