# 0010 Treat every document as hostile

- Status: Accepted
- Date: 2026-12-28
- Review: not needed; recorded after the decision

## Context

Web applications put user input into documents. On shared hosting, one request that uses up the memory or runs for minutes hurts the whole site, and a PHP memory error cannot be caught.

## Decision

Files are read only inside the document's base folder, by one class. Remote files are off. Limits cover size, nesting, elements, pages, images, fonts and time. Markup is checked before PHP's parser sees it. Every hostile input must end in a finished PDF or a `PapyrusException`, within 128 MB.

## Alternatives

| Option | Why not |
|---|---|
| Trust the HTML, and leave cleaning to the user | Cleaning HTML does not stop documents built to use up memory |
| Rely on `memory_limit` alone | Ends in a fatal error that the application cannot handle |

## Consequences

- Some very large legitimate documents need higher limits, which users can set.
- Every parser and every loop over input needs a limit and a test.
- Fixes for the first security review of the whole pipeline are in progress.
