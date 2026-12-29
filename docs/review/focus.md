# Table layout and the layout contract

The implementation of ADR 0012, and how blocks, lines and tables break across pages. The first review could not open the source, so give the overall architecture a first look too.

Questions:

1. The three questions at the end of ADR 0012.
2. Can `Constraints`, `Fragment` and `BreakToken` carry a float beside a wrapping paragraph, a flex line and grid tracks? If not, what is the smallest change that keeps block pagination as it is?
3. Which input could still use up 128 MB of memory or run for minutes, although `Budget` and `Limits` are checked?

Files:

- `src/Layout/*.php`
- `src/Budget.php`
- `src/Limits.php`
- `src/Paged/*.php`
- `src/Document.php`
