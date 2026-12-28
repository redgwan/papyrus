# 0009 Licence and dependency policy

- Status: Accepted
- Date: 2026-12-28
- Review: not needed; recorded after the decision

## Context

Papyrus is MIT, so that anyone can use it in any product. Several well-known PHP PDF libraries are GPL or LGPL.

## Decision

**Code.** Papyrus is implemented independently. Code may be ported only from projects under MIT, BSD, ISC, Apache-2.0 or similar licences, with the source and notice in `THIRD_PARTY_NOTICES.md`. Never copy code, tests, fonts or data from mPDF (GPL), dompdf and its libraries (LGPL), TCPDF and tc-lib (LGPL) or ivopdf (AGPL). Their public documentation may be read for feature lists.

**Dependencies.** Prefer none at runtime. Before one is added, `composer deps -- vendor/name` must pass, and its ADR records:

1. licence, of the package and everything it needs;
2. upkeep: last release, maintainers, open issues, not abandoned;
3. installation on every supported PHP version, with no further extensions;
4. transitive dependencies and known vulnerabilities;
5. why our own code would not do.

Development tools follow the same rules, but may need other extensions. CI checks the installed packages on every change.

## Alternatives

| Option | Why not |
|---|---|
| Allow LGPL dependencies | Leaves users with duties that MIT does not have |

## Consequences

- Some features take longer because existing code cannot be used.
- The automatic check finds names and licence texts, not copied code. Reviewers still have to look.
