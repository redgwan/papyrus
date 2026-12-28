# 0008 Only bundled or supplied fonts, and repeatable output

- Status: Accepted
- Date: 2026-12-28
- Review: not needed; recorded after the decision

## Context

A PDF that uses whatever fonts a server has looks different on every machine, and cannot be tested reliably.

## Decision

Papyrus uses its bundled Noto fonts (SIL Open Font License) or fonts the user supplies, and never searches the system. Text without a glyph gives a warning. With a fixed date, the same input gives the same bytes.

## Alternatives

| Option | Why not |
|---|---|
| Search system fonts | Different results per server |
| Bundle no fonts | Nothing would work without setup |

## Consequences

- The package grows with every bundled font, so large ones (CJK) need another way to be supplied.
- Output can be compared byte for byte in tests.
