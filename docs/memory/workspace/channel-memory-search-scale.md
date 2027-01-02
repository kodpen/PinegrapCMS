---
name: channel-memory-search-scale
description: How long the memory search, the index and the count by project take at 5,000, 10,000 and 15,000 records, and where the search passes 300 ms
---

## How long does a memory search take in a large memory?
- Measure (2027-01-02, MariaDB 10.11, one memory, a word found nowhere so every row is read; median of 9), plain word / Turkish word with an I letter (#24401):
  - 4,000 characters a record: 5,000 records 140 / 229 ms; 10,000 222 / 451 ms; 15,000 405 / 677 ms.
  - 15,000 records: of 2,000 characters 218 / 348 ms; of 1,000 characters 124 / 199 ms.
- The time follows the characters kept. With records of 4,000 characters 300 ms is passed near 12,000 records, for a word with an I letter near 6,500.
- A word found often answers in about 2 ms at any size, as the page is full before the rows end.

## And the index and the count by project?
- At 15,000 records: the 500 rows of the index 1.2 ms without texts, 4 ms whole; the count by project 21 ms.

## Is there an index for it?
- None. `EXPLAIN` shows `idx_channel` by `channel_id`, then every row of that memory is matched. A FULLTEXT index is a schema step, the owner's decision.

Related: channel-memory-search.md, assistant-memory-brief-reads.md
