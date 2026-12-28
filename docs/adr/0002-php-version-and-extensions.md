# 0002 PHP 8.4 and three extensions

- Status: Accepted
- Date: 2026-12-28
- Review: not needed; recorded after the decision

## Context

Reading HTML correctly needs an HTML5 parser. PHP 8.4 has one built in (`Dom\HTMLDocument`), with CSS selector matching.

## Decision

PHP 8.4 or later, with `dom`, `mbstring` and `zlib`. `gd` is optional. `intl` is never required. CI tests PHP 8.4, 8.5 and 8.6.

## Alternatives

| Option | Why not |
|---|---|
| PHP 8.2 or 8.3 | Would need an HTML5 parser and selector engine in PHP: slower, and another dependency |
| Require `intl` | Often missing on shared hosting, and its results change with the ICU version |

## Consequences

- Hosts with older PHP cannot use Papyrus.
- Unicode rules that depend on the PCRE version are written out in our own code. PCRE2 10.46 broke lines inside words that 10.44 kept whole.
