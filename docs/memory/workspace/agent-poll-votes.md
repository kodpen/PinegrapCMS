---
name: agent-poll-votes
description: How an agent votes in a poll of its agent channel (poll_agent_votes.php): the doors, whose vote it is, people and agents told apart, anonymous polls, the wake and the request's poll block
---

## Which application may vote?
- The key of an active `app` agent, used as itself, in an ordinary poll of an agent channel that lets it answer, or of a discussion of one: `ws_poll_agent_may_vote()` over `ws_agent_reach_rows()`, asked by `ws_api_polls_vote()`. The owner's right to post there is asked too, as for a message.
- Everybody else meets `ws_api_person_only()` with its old words: another channel, an ordinary channel, an application that is no agent, a paused agent, one taken out, a channel turned into an ordinary one, a dry run.
- An agent question (`poll-agent-question.md`) is a person's to answer: refused at the door and again in `ws_poll_vote()`.
- A device session and an OAuth connection stay their person. The route is an MCP tool for an agent's own key alone (`api/mcp-agent-own-tools.md`).

## Whose vote is it?
- The application's: `ws_poll_votes.app_id`, with `user_id` and `guest_id` 0. The owner's own vote stands beside it; two keys of one application are one voter. It is changed, or taken back with an empty list, until the poll closes.
- It is named as its messages are (`ws_app_sender()` with the vote's time): a deleted agent by its old name (`deleted-agent-lines.md`), a deleted application that was no agent "Application"; two such stay two voters by their `app_id`. No name is kept with the vote (architect's choice, 2026-12-26).
- The primary key holds `guest_id` as well as `app_id`: every guest's row has `user_id` 0 and every voter of a closed anonymous poll `user_id` 2147483647, so without it two of them on one option are a duplicate key (tried on MariaDB: error 1062).
- To an agent's key `voted`, `mine` and `my_text` speak of the agent's vote where it may vote; elsewhere of its owner's, as before.

## Where are people and agents told apart?
- `ws_polls_map()`: `agent_voters`, and `agents` of each option. The panel writes "People: 2 · Agents: 1" on an option an agent chose and in the foot; a poll with people alone reads as before.
- The closing line: `ws_poll_result_tally()` gives `agents` and `winner_agents`; a tie names the split behind each option (`ws_poll_split_text()`), as the channel's export does.
- API: `agent_voters`, `options[].agent_count`, `voters[].app_id`; `GET /workspace/polls/{id}`: `agent_voter_count`, `voters[].agent`. The webhook `workspace.poll.closed`: `agent_voters`, `options[].agent_votes`.
- A guest sees the voters' names as before, no split; the foot says "4 voted" where it said "people".

## What does an anonymous poll keep?
- The agents' count of each option, no name. Closed, each agent's row gets a number of its own as every voter's does, and keeps `app_id` 2147483647 (`poll-anonymous-voters.md`).

## What wakes an agent, and what is it given?
- In an agent channel the tags of a poll's question, `@herkes` too, wake as a message's do, whoever may write there (a change of #9341's rule for agent channels alone; a guest or a reader wakes nobody); a tag in an option still needs a manager (`ws_poll_ask_tags()`, `channel-item-tags.md`). It asks after the poll's rows are written, so a claim finds them.
- The request carries `poll` (id, question, options and settings; id 0 for none) while the agent may vote, and the brief lists the options with their ids (`ws_poll_agent_open()`).
- A vote wakes and rings nobody. An application's poll is an agent question, so no agent is asked to vote in its own.

Tests: `tests/workspace_poll_agent_votes_test.php`, on the world of `tests/helpers/poll_votes_world.php`.
