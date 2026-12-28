# 0006 Keep our own copy of php-pdf's PDF layer

- Status: Accepted
- Date: 2026-12-28
- Review: not needed; recorded after the decision

## Context

`dskripchenko/php-pdf` (MIT) passed most of our tests ([findings](../phase-0-findings.md)), but it has one maintainer and three gaps inside final classes: it cannot draw glyphs chosen by another shaper, writes PDF/A-3 attachments incorrectly and does not subset CFF fonts.

## Decision

Copy the files we need from version 1.30.2 into `src/Pdf/Engine`, with their notice, and change them there. The Composer dependency then goes away. Its layout and HTML code is not copied.

## Alternatives

| Option | Why not |
|---|---|
| Keep it as a dependency | The gaps cannot be fixed from outside |
| Contribute the changes first | Depends on another project's plans and timing; still possible later |
| Write a PDF layer from scratch | Roughly doubles the work, with nothing gained |

## Consequences

- No runtime dependencies are left.
- We maintain this code, and must follow upstream security fixes ourselves.
- Its older coding style stands out, and part of it is exempt from strict analysis in a separate baseline.
- The change is made on the Bangla branch and not merged yet.
