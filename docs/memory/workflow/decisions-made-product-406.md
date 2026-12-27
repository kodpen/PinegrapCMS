---
name: decisions-made-product-406
description: Decisions made, product part 406 (2026-12-26, owner; architect): agents vote in an agent channel, an answer others read, the letter's two sums, a number box's total, an exchange's revenue
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-405.md`.

## May an agent vote in a poll? (owner, 2026-12-26, said to the architect)
- His words: "ajanlar ajan kanalında kısıtlı olmak şartıyla anketlere katılabilsinler". Before, a vote was a person's alone and an application's key was refused.
- Architect's shape: only in an agent channel, only an application that is an agent of that channel, with its key used as itself; a device session or an OAuth connection stays its person. Only an ordinary poll: a question an application asked of people is still answered by a person alone.
- The vote is the application's own and is shown so: its name and mark among the voters, and the result tells people and agents apart for each option and in the line a closed poll leaves. In an anonymous poll the agents' count is given without names.
- A poll that mentions the agent or everyone wakes it as a message does; the request carries the poll's id, question and options. One vote, changed or taken back until the poll closes. Everywhere else the refusal stays, word for word. Column: `decisions-made-schema-130.md`.

## What may an answer draw on that others read? (architect, 2026-12-26, rule only)
- An assistant's answer written where others read it draws on that place and on what every reader of it may read; with a guest there, on the place alone. Not on another private place, a direct message, the asker's own talk or their memory. It offers the rest in the asker's own talk and names no place it left out.
- One function tells it; every assistant, a flow's job and a scheduled job that write into a channel ask it. A record the asker names keeps the asker's right.
- An application's general reads name the request they work on; without it they are given what everybody reads. A reading tool asks the same gate for a record as the tool made for that kind of record.

## What does the reconciliation letter ask to be agreed where a deposit is held? (architect, 2026-12-26)
- Two sums, each by itself, for each currency: the balance without the deposits, and the deposit held (ours with a supplier too). The net stands below as a line that explains. A deposit is no payment of the debt. A letter already sent stays; a saved template keeps working.

## What does a form's Summary show for a number box? (architect, 2026-12-26, issue 19476)
- A number box keeps the kind "number" on its field at a design save; an upgrade step marks existing forms from their stored designs. Such a field shows total, average, smallest, largest and how many answers were empty.
- A choice's card may count "the sum of" one of the form's number boxes instead of answers ("people, not answers"); kept in the address. The total on the site is not part of it.

## How do sums count an order that follows a return? (architect, 2026-12-26)
- Every sum of revenue takes what the return paid off the exchange order, through one expression: the first order's day keeps its figure, the exchange's day shows the difference. Figures by product take the returned lines off by the return's own rows.
- The sales tax report counts the returned goods with the first order's own tax, on the day the exchange order was made. A webhook and the API keep the order's total and name what the return paid beside it.

## What is kept of a change an assistant makes to a memory? (architect, 2026-12-26)
- Undo is the proposal card's own. Every write an assistant or an application makes to a memory writes one Site Log line (for whom, through which assistant, which record, added, corrected or removed), never the text, and for a person's own memory the id alone (`workspace/assistant-memory-writes.md`).
