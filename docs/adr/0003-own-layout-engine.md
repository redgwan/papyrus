# 0003 Our own CSS and layout engine, with a published subset

- Status: Accepted
- Date: 2026-12-28
- Review: not needed; recorded after the decision

## Context

The php-pdf library has its own HTML layout, but it approximates text beside floats and lacks grid areas and explicit row placement. Existing PHP libraries with fuller layout have licences we cannot use.

## Decision

We write the CSS parser, cascade and layout ourselves, following the CSS specifications. [css-support.md](../css-support.md) lists what works. Anything ignored adds a warning to the result.

## Alternatives

| Option | Why not |
|---|---|
| Use php-pdf's layout | Weak where Papyrus needs to be strong |
| Port Taffy (MIT) for flex and grid | It has no page breaking; we use it as a reference only |

## Consequences

- The largest part of the work is ours.
- Page breaking, warnings and limits can be built in from the start.
- We must not claim full CSS support.
