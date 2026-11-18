# Personal-data privacy contributor opt-out

## Decision

The knowledge-base package does not register a Core privacy exporter and eraser, although its migrations create a user_agent_hash column.

## Reason

Article feedback is pseudonymous (visitor and browser hashes, no account), not findable by email or account.
