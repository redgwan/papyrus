# 0001 Pure PHP, without a browser engine

- Status: Accepted
- Date: 2026-12-28
- Review: not needed; recorded after the decision

## Context

Papyrus must run on shared hosting such as cPanel, where people can upload PHP files but cannot install programs, run servers or load native libraries.

## Decision

Everything is PHP. No browser, no server, no binaries and no FFI.

## Alternatives

| Option | Why not |
|---|---|
| Headless Chromium | Cannot be installed on shared hosting |
| A hosted rendering service | Documents would leave the user's server |
| A compiled helper or FFI | Usually disabled on shared hosting |

## Consequences

- Installs with Composer alone.
- **It will never support all of CSS.** That needs a browser engine. See [0003](0003-own-layout-engine.md).
- Speed and memory need constant attention: CI has a benchmark with limits.
