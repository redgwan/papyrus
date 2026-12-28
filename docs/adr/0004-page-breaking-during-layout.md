# 0004 Break pages during layout

- Status: Accepted
- Date: 2026-12-28
- Review: not needed; recorded after the decision

## Context

Splitting a finished layout into pages goes wrong for tables, floats, flex and grid, and is hard to add later.

## Decision

Layout runs one page at a time. Each layout mode gets the space left on the page and returns a fragment and a break token that says where to resume. The rules are in [architecture.md](../architecture.md#page-breaking).

## Alternatives

| Option | Why not |
|---|---|
| Lay out one long page, then cut it | Cuts through lines and rows; repeated headers and footnotes change what fits |

## Consequences

- Every new layout mode must support stopping and resuming, which makes each one harder to write.
- Memory stays nearly flat, because finished pages are released.
- Things that need the whole height, such as a background centred over a split block, are approximated.
