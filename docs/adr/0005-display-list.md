# 0005 A display list between layout and PDF

- Status: Accepted
- Date: 2026-12-28
- Review: not needed; recorded after the decision

## Context

Layout code that writes PDF directly can only be tested by reading PDFs, and ties the project to one PDF library.

## Decision

Painting produces a list of drawing commands per page, in CSS pixels. Only `src/Pdf` turns them into PDF, behind the `PdfBackend` interface.

## Alternatives

| Option | Why not |
|---|---|
| Let layout call the PDF library | Hard to test and to replace |

## Consequences

- Layout and painting are tested without a PDF.
- The PDF layer could be replaced, as [0006](0006-pdf-layer.md) shows.
- Each new drawing feature needs a command and backend support.
