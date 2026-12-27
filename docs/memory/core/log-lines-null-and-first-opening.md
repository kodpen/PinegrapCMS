---
name: log-lines-null-and-first-opening
description: Two shapes that write a line into the PHP error log while the answer is right: array_filter(…, 'strlen') over a list that holds null, and a session array read before the screen wrote it
---

## Why did array_filter(…, 'strlen') write a deprecation?
- `strlen(null)` is deprecated from PHP 8.1 on, and `'strlen'` as the callback is handed every value as it is. A list with a value that may be null casts it to text first, or leaves null out by itself; 0 and '0' stay, which is why `array_filter()` alone does not do.
- A list the assistant's reader opens without a total has `total` null: `ws_side_read_hand()` tells no `in_all`; a total of 0 is told (#21945).

## Why did the first opening of a screen write "Undefined array key"?
- `$_SESSION['software'][<screen>]` is written only when the address carries something to keep. `calendars.php` read the whole array for its `data-pg-records-view` mark; it reads it with `?? null`, so the mark of an untouched screen is the one it was (#21946).
