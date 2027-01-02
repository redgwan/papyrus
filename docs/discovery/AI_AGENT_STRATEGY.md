# AI agent strategy

How coding agents such as Claude Code, Codex, Cursor, GitHub Copilot and OpenCode find Papyrus, decide whether it fits, and write correct code with it. This is a plan: none of the files described here exist yet. Outside facts were read on the linked pages on 2 January 2027.

## Summary

1. **Correct, short Markdown in the repository comes first.** Every other channel copies it.
2. **One agent skill**, `papyrus-pdf`, is the main product for agents.
3. **`AGENTS.md`** helps agents that work on Papyrus itself. It does not help the developers who use it.
4. **Laravel Boost** is the only channel found that reads agent files from a Composer package by itself. It costs two small files.
5. **`llms.txt`** is cheap and worth generating, but expect little from it.
6. **No MCP server of our own** for now.

## What is missing today

| Gap | Effect on an agent |
|---|---|
| Not on Packagist, no release | `composer require redgwan/papyrus` fails. An agent that tries it concludes that the package does not exist |
| GitHub's `main` branch has only the README, the licence and pictures | Links to the documentation and examples lead nowhere |
| No description, topics or homepage on GitHub | Searches have little to match |
| No page that lists the public classes and methods | Agents guess method names from mPDF or Dompdf |
| Flexbox and grid are ignored with a warning | Agents like to write flexbox. The PDF is made, but looks wrong |
| Warnings are easy to overlook | Agents do not know that `warnings()` tells them what to correct |

The last two matter most. An agent that knows "no flexbox, use a table or floats, then read `warnings()`" avoids most failures.

## The ten abilities

What an agent should be able to do, and what gives it that ability.

| # | Ability | Where it comes from |
|---|---|---|
| 1 | Find Papyrus when asked for a PDF in PHP | Packagist keywords, GitHub topics, comparison pages |
| 2 | Judge whether it fits | The first section of the skill: when to use it, and when not |
| 3 | Install it | `composer require`, and the PHP and extension check |
| 4 | Make a first document | One complete example that runs |
| 5 | Use the right API | `references/api.md`, made from the code |
| 6 | Write CSS that works | `references/css.md`: what works, what is ignored, what to use instead |
| 7 | Handle fonts and languages | `references/fonts-and-languages.md` |
| 8 | Check the result | Read `warnings()`, check `pageCount()`, look at a picture of the page |
| 9 | Correct common faults | `references/troubleshooting.md`, by symptom |
| 10 | Move a project from mPDF | `references/from-mpdf.md`, from the existing guide |

## The skill

Skills follow an [open format](https://agentskills.io/specification): a folder with a `SKILL.md`, whose name equals the `name` field. The specification recommends fewer than 500 lines and references one level deep.

```
skills/papyrus-pdf/
  SKILL.md                         about 150 lines
  references/
    api.md                         public classes and methods, generated
    css.md                         works, ignored, use instead
    paged-media.md                 page size, headers, numbers, contents
    fonts-and-languages.md
    pdf-a-and-e-invoices.md
    from-mpdf.md
    troubleshooting.md
  examples/
    invoice.php  report.php  book.php  letterhead.php  laravel-response.php
```

Front matter, with only fields from the specification:

```yaml
---
name: papyrus-pdf
description: Create PDF files from HTML and CSS in PHP with redgwan/papyrus. Use for invoices, reports, certificates, letters, books and PDF/A or Factur-X files in a PHP 8.4+ project, for Bangla, Hindi or Arabic PDFs, or to replace mPDF. Not for pages that need JavaScript, flexbox or grid.
license: MIT
compatibility: PHP 8.4 or later with dom, mbstring and zlib
---
```

What the main file must say, in this order:

1. When to use Papyrus, and when to choose something else.
2. Installation, and how to check it.
3. One complete example.
4. Five rules:
   - Lay out with blocks, tables and floats. Flexbox and grid are ignored.
   - Pass the folder that holds the pictures and fonts, or they are not loaded.
   - Always read `warnings()` and act on it.
   - Use the included fonts, or name a font file. The server's own fonts are never used.
   - Until the security review is finished, use it only with HTML you trust.
5. A table that says which reference file answers which question.

**Rules for the content.** Every example is a file that the tests run. Each statement about CSS comes from [css-support.md](../css-support.md). Features being built are not mentioned until they are merged.

## Where agents look

| Agent | Project skills | Instruction file |
|---|---|---|
| [Claude Code](https://code.claude.com/docs/en/skills) | `.claude/skills/` | `CLAUDE.md`; [`AGENTS.md` if there is no `CLAUDE.md`](https://code.claude.com/docs/en/memory) |
| [Codex](https://learn.chatgpt.com/docs/build-skills.md) | `.agents/skills/` | `AGENTS.md` |
| [Cursor](https://docs.grok.com/build/agents-window/skills) (its documentation now lives at this address) | `.agents/skills/`, `.cursor/skills/`, also `.claude/skills/` | `AGENTS.md` |
| [GitHub Copilot](https://docs.github.com/en/copilot/concepts/agents/about-agent-skills) | `.github/skills/`, `.claude/skills/`, `.agents/skills/` | `AGENTS.md`; `CLAUDE.md` in most of its products |
| [OpenCode](https://opencode.ai/docs/skills/) | `.opencode/skills/`, `.claude/skills/`, `.agents/skills/` | `AGENTS.md`, else `CLAUDE.md` |
| [Antigravity](https://antigravity.google/docs/skills) | `.agents/skills/` | `AGENTS.md`, `GEMINI.md` |

**No agent documents that it searches Composer's `vendor/` folder.** Shipping the skill inside the package is therefore not enough; the developer has to install it.

## Distribution

| Channel | What we add | Judgement |
|---|---|---|
| [`npx skills add redgwan/papyrus`](https://github.com/vercel-labs/skills) | Nothing; it finds `skills/` | **First choice.** Works for many agents, needs Node |
| [Claude Code plugin marketplace](https://code.claude.com/docs/en/plugin-marketplaces) | `.claude-plugin/marketplace.json` | Do it; one file, and [Codex reads it too](https://developers.openai.com/plugins/build/plugins.md) |
| [Laravel Boost](https://laravel.com/docs/13.x/boost) | `resources/boost/guidelines/core.blade.php` and `resources/boost/skills/papyrus-pdf/SKILL.md` | Do it. Boost finds them in every package that the application requires directly |
| [Context7](https://context7.com/docs/library-owners) | `context7.json` | Do it after the first release |
| [GitMCP](https://gitmcp.io) | Nothing | Works for any public repository |
| A copy command in the package, such as `vendor/bin/papyrus skill` | A small tool | Later, and only if people ask |

Two copies of the skill would drift apart. Keep one source in `skills/`, make the Boost copy with a script, and let CI fail when they differ.

`skills/` may be left out of the Composer archive. `resources/boost/` must stay in it, or Boost cannot find it.

## `AGENTS.md` and `CLAUDE.md`

[`AGENTS.md`](https://agents.md/) is for agents that change Papyrus. Aim for fewer than 200 lines:

- setup, and the commands for tests, analysis and the licence check;
- a map of the folders, with a link to [architecture.md](../architecture.md);
- rules that must hold: no runtime packages, no code from GPL, LGPL or AGPL projects, no test switched off, a warning for input that is ignored;
- how to add a CSS property, step by step;
- security problems are reported privately, never in an issue or a commit.

`CLAUDE.md` contains one line, `@AGENTS.md`, so that the text exists once.

## `llms.txt`

The [proposal](https://llmstxt.org/index.md) asks for a Markdown file with a title, a summary and lists of links. `llms-full.txt`, one file with all the text, is a habit and not part of the proposal.

- **Evidence is sober.** [Ahrefs](https://ahrefs.com/blog/llmstxt-study/) looked at 137,210 websites: 97% of their `llms.txt` files were not requested once in May 2026. [Google says](https://developers.google.com/search/docs/fundamentals/ai-optimization-guide) that such files are not needed for its search.
- **Still worth it**, because the documentation tool can generate both files.
- **More useful:** a plain `.md` copy of each page, linked with `rel="alternate"`. Agents that open a page then get clean text.

## Should Papyrus have an MCP server?

**Not now.** An MCP server would have to run somewhere or be installed by every user, and it would need care and security updates. What it could offer is already covered: documentation by the skill and Context7, rendering by running PHP.

Look at it again if users ask for a tool that renders HTML and returns page pictures and warnings. That could be a local PHP command instead.

## Keeping it correct

| Check | When |
|---|---|
| Every code example in the skill and the documentation runs | Each push |
| `references/api.md` equals the public API in the code | Each push |
| The CSS list equals `css-support.md` | Each push |
| Skill format, with the specification's `skills-ref validate` | Each push |
| The evaluation below | Before each release |
| Folder names and formats of the agents, which change often | Every three months |

**Evaluation.** Give ten fixed tasks to two or three agents, in an empty project, with and without the skill: an invoice, a table of 200 rows, a Bangla certificate, a flexbox page to convert, a move from mPDF, and so on. Count three things: does it run, are there warnings left, does the page look right. If the skill does not improve the count, change the skill.

## Open questions

1. Which agents do the first users have? The order of work above assumes Claude Code, Codex, Cursor and Copilot.
2. Who runs the evaluation? It costs agent usage for each release.
3. Do agents that load skills from `.claude/skills/` also do so inside `vendor/`? This is not documented, so the plan does not rely on it.
