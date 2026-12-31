# Architecture decision records

An ADR records one significant decision: the reason for it, what else was considered, and what it costs. Write one when a change:

- moves a boundary between namespaces or changes a contract in [architecture.md](../architecture.md);
- adds a dependency, a required extension or bundled data;
- changes the public API, the output format or the security model;
- would be expensive to undo.

Copy [template.md](template.md) to the next number. A **major** change gets an independent review while its ADR is still *Proposed*, before the code is written ([how](../review/README.md)). An accepted ADR is not rewritten: a new one supersedes it.

| ADR | Status |
|---|---|
| [0001 Pure PHP, without a browser engine](0001-pure-php.md) | Accepted |
| [0002 PHP 8.4 and three extensions](0002-php-version-and-extensions.md) | Accepted |
| [0003 Our own CSS and layout engine, with a published subset](0003-own-layout-engine.md) | Accepted |
| [0004 Break pages during layout](0004-page-breaking-during-layout.md) | Accepted |
| [0005 A display list between layout and PDF](0005-display-list.md) | Accepted |
| [0006 Keep our own copy of php-pdf's PDF layer](0006-pdf-layer.md) | Accepted |
| [0007 Our own text shaper, checked against HarfBuzz](0007-text-shaping.md) | Accepted |
| [0008 Only bundled or supplied fonts, and repeatable output](0008-fonts-and-repeatable-output.md) | Accepted |
| [0009 Licence and dependency policy](0009-licence-and-dependency-policy.md) | Accepted |
| [0010 Treat every document as hostile](0010-hostile-input.md) | Accepted |
| [0011 Independent review](0011-independent-review.md) | Accepted |
| [0012 Table layout and tables across pages](0012-table-layout.md) | **Proposed**, waiting for review |
| [0013 Right-to-left text](0013-right-to-left-text.md) | **Proposed**, waiting for review |
| [0015 Importing existing PDFs](0015-pdf-import.md) | **Proposed**, waiting for review |
| [0019 Floats](0019-floats.md) | **Proposed**, not yet reviewed externally |
| [0020 Web-platform-tests without a browser](0020-web-platform-tests.md) | Proposed |
| [0021 Counters, references to pages and running headers](0021-counters-and-page-values.md) | **Proposed**, waiting for review |
| [0022 Scopes in the display list](0022-scopes-in-the-display-list.md) | **Proposed**, waiting for review |
| [0024 CFF subsetting, font collections and CJK line breaking](0024-cjk-fonts-and-line-breaking.md) | **Proposed**, waiting for review |
| [0025 Footnotes](0025-footnotes.md) | **Proposed**, not yet reviewed externally |
| [0026 Positioning and inline-block](0026-positioning-and-inline-block.md) | **Proposed**, not yet reviewed externally |

ADRs 0001 to 0010 were written on 28 December 2026 for decisions already made in Phases 0 and 1.
