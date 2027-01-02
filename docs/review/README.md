# Review process

Claude writes Papyrus and answers for its architecture. ChatGPT reviews it independently. Its findings are **proposals**: each one is checked against the source before anything changes ([ADR 0011](../adr/0011-independent-review.md)).

## When

| Trigger | Scope |
|---|---|
| Every Sunday, from 3 January 2027 | What changed since the last review, and the topic in [focus.md](focus.md) |
| A major architectural change | Its *Proposed* ADR, **before** implementation |
| The end of a phase, and before every release | Everything since the last review |
| A new parser, file format or other handling of untrusted input | That code |
| A new dependency or ported code | Its ADR and notices |

Smaller changes need the usual review by a separate Claude agent, not an external one.

## Steps

1. **Write the prompt.** Set the topic, the questions and the source files in [focus.md](focus.md). The prompt holds the ADRs that it names by path, or all *Proposed* ones if it names none. On a clean, pushed commit, run `composer review`. It runs the tests, static analysis, benchmark, dependency and licence checks, and writes two files to `build/review/`: `papyrus-review-prompt-<date>.md`, and `papyrus-source-<date>.md` with the code. Together they are complete, because each review starts in a new chat that knows nothing of earlier ones and may not be able to open the repository.
2. **Ask.** The project owner attaches both files in a new chat with the reviewer. The answer is again one Markdown file: a prompt for Claude.
3. **Record.** Copy [report-template.md](report-template.md) to `reports/YYYY-MM-DD-topic.md` and enter every finding, unedited in meaning.
4. **Verify.** Read the code each finding names and reproduce it with a test or script. Record the verdict and the evidence:

   | Verdict | Meaning |
   |---|---|
   | Confirmed | Reproduced, or plain from the source |
   | Partly | Real, but smaller or different from what was reported |
   | Rejected | Wrong, or the cost outweighs the gain; say why |
   | Unproven | Could not be settled; say what would settle it |

5. **Decide and rank.** Confirmed findings get a priority and a task. If one would change the architecture, weigh the consequences in an ADR first.
6. **Fix** through the normal Git workflow: branch, a test that fails without the fix, checks, review, pull request.
7. **Close.** Add the fixing commit to the report. A review is finished when every finding has a verdict and no P0 or P1 is open.

## Priorities

| | Meaning | When |
|---|---|---|
| P0 | Data leak, code execution, licence breach, or wrong output without a warning in common documents | Now; blocks merging |
| P1 | Crash or hang on hostile input, broken contract, or a rule of an ADR broken | Before the next release |
| P2 | Wrong output in rare cases, slow path, missing tests for risky code | Planned in the current phase |
| P3 | Clarity, small cleanups, ideas | When the code is next touched |

## Security findings

The repository is public. **Never publish the details of a security problem that is not fixed yet**, in a report, issue, commit message or pull request. Write "1 security finding withheld until fixed", and add the details once the fix is merged.

## Topics still to review

No external reviewer has seen these yet. Put them in [focus.md](focus.md) next.

- `TableLayout`: repeated headers and footers, a `rowspan` over a page break, a nested table inside a split cell.
- `HtmlLoader`, `MarkupGuard` and `AssetLoader`: can a hostile document read a file, open an address or address an object that the caller did not allow?
