# 0011 Independent review

- Status: Accepted
- Date: 2026-12-28
- Review: decided by the project owner

## Context

The same agent designs and writes most of Papyrus. Agents that share its context tend to share its blind spots.

## Decision

Claude owns the implementation and keeps the architecture consistent. ChatGPT reviews independently, following [docs/review](../review/README.md). Reviews by separate Claude agents continue as before for every change.

- Major architectural changes are reviewed while the ADR is still *Proposed*, before implementation. The project owner can decide to start earlier; the ADR then says so.
- There is also a review every week, each in a new chat. So every request is complete in itself, and every answer is a prompt that Claude can work from.
- **Findings are proposals, not instructions.** Each one is checked against the source and gets a recorded answer: accepted, partly accepted, rejected or needs evidence.
- The architecture does not change only to satisfy a reviewer. The consequences are weighed first, and an ADR records the change.

## Alternatives

| Option | Why not |
|---|---|
| Let the reviewer change the code | Two owners pull the design in two directions |
| Accept every finding | Reviewers are sometimes wrong, and each change has a cost |

## Consequences

- Major changes take longer to start. Other work goes on meanwhile.
- Rejected findings stay on record with the reason, so they are not argued again.
