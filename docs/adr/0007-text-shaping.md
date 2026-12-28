# 0007 Our own text shaper, checked against HarfBuzz

- Status: Accepted
- Date: 2026-12-28
- Review: not needed; recorded after the decision

## Context

Bangla, Hindi, Arabic and similar scripts need glyphs chosen, joined and moved by rules in the font. php-pdf matched HarfBuzz, the reference, on 3 of 12 Bangla test words.

## Decision

Write an OpenType shaper in PHP in `src/Text/Shaping`, porting from HarfBuzz (Old MIT licence) with its notice. Its output must equal HarfBuzz's for fixed word lists, stored as test data. Bangla comes first.

## Alternatives

| Option | Why not |
|---|---|
| HarfBuzz through FFI or a binary | Rules out shared hosting |
| Improve php-pdf's shaper | Its design covers too little of OpenType |

## Consequences

- Each further script needs its own rules and word list on the same engine.
- Matching HarfBuzz shows that letters join correctly. A fluent reader must still judge the result.
- The shaper reads untrusted fonts, so it needs limits and a security review.
- The code is on the Bangla branch and not merged yet.
