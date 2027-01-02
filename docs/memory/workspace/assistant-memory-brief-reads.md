---
name: assistant-memory-brief-reads
description: What a request to an assistant reads of the memory: the index without the texts, then the texts that may be given whole, a few at a time; time and peak memory before and after
---

## What does a request to an assistant read of the memory?
- `ws_memory_brief()` (`includes/workspace/assistant_memory.php`) reads the rows of the three memories without `text` (`ws_memory_rows()` with `$whole` false), then the texts apart (`ws_memory_texts()`), #24401. Before, each request read up to 500 whole rows of each memory to give a few texts.
- Texts are read for the pinned general records alone; in a flow's job for every record of the general and the channel's memory, as each may be given whole.
- They are read 50 at a time (`WS_ASSISTANT_MEMORY_TEXTS_READ`), each batch dropped once tried; a record whose line alone no longer fits is not asked for. What is given is letter for letter what whole rows gave.

## What did it save?
- Measure (2027-01-02, PHP 8.6, 500 records of 4,000 characters in each memory, 5 to 13 of them pinned; median of 15): a talk 11 to 5 ms, a channel 12 to 5 ms, peak memory 11.4 to 0.65 MB. A flow's job 19 to 22 ms, peak 11.4 to 1.8 MB: its texts are all read, in more queries.

## Why is the length not asked of the database first?
- Tried: `CHAR_LENGTH()` and a look at both ends took 12 ms for 500 texts, sending the texts themselves 3 ms; the job took 40 ms. Batches of 100 or 200 were no faster than 50 and held more.

## Who else reads whole rows?
- The Memory tab (`ws_memory_panel_part()`): its edit drawer is filled from the row's text and its version is a hash of it, so a shortened text will not do there.

Tests: `tests/assistant_memory_test.php`.

Related: assistant-memory-digest.md, channel-memory-search.md
