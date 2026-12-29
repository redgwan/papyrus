# 0020 Web-platform-tests without a browser

- Status: Proposed
- Date: 2026-12-29
- Review: not needed: test tooling, no change to the product

## Context

[web-platform-tests](https://github.com/web-platform-tests/wpt) (WPT, BSD-3-Clause) are written for
browsers. Two kinds need none: a *reftest* names a reference page that must look the same
(`rel=match`) or different (`rel=mismatch`), and a *check-layout* test states sizes in `data-*`
attributes, which a script compares. Of the areas chosen, about 5,900 tests are of these kinds and
need no other JavaScript (commit `1fdab6e3`, 29 December 2026).

The danger is a pass that proves nothing: when the test and the reference lose the same thing, they
still look alike.

## Decision

- `tests/Wpt/Runner.php` gives each test one outcome:

  | Outcome | Meaning |
  |---|---|
  | pass | Looks like its reference, or has the stated sizes |
  | fail | Does not |
  | unsupported | Papyrus gave any warning for the test or its reference, or the runner cannot judge it |
  | blank | Nothing was drawn, so nothing was compared |
  | error | Papyrus threw |

- Reftests are compared as pictures, not as display lists: a test and its reference usually draw the
  same thing with different commands. Both are rendered by Papyrus and drawn by `pdftoppm` at three
  pixels per CSS pixel, without smoothing of shapes. They differ if some block of 3 x 3 pixels does.
  `pdftoppm` rounds an image outwards and a filled shape at the same place to the nearest pixel, so
  thinner differences come from it, not from Papyrus. The "totalPixels" of a test's `fuzzy` meta
  is compared with the number of CSS pixels where such a block starts; "maxDifference" with the
  largest difference of a channel there.
- The page is WPT's window, 800 x 600 px, or for print tests its paper, 5 x 3 in with 0.5 in
  margins. All pages are compared, up to 50; Papyrus may make no more. The body gets a browser's
  margin of 8 px through `:where(body)`, which every rule of the test overrides.
- Check-layout sizes are read from Papyrus's fragments. An element is found by a background colour
  given to it for the purpose. Width, height, client size and offsets are checked; any other
  `data-*` expectation makes the test unsupported. No script is ever run.
- The tests are a sample: every reftest and check-layout test of the areas listed in
  `tools/wpt-import.php`, thinned to 50 of each kind per area by a hash of the path. The choice
  does not look at results. The files are copied into `tests/Wpt/web-platform-tests/` from a pinned
  commit, so CI needs no network. Tests that use a font under another licence than the tests', or
  under none, are left out.
- `tests/Wpt/tests.txt` lists each test with its outcome. CI fails when a listed pass is lost or a
  test newly ends in an error. Other changes are printed only, so that merging a feature does not
  break it; after merges the lead runs `php tools/wpt.php --update`, which rewrites the list and
  [wpt-results.md](../wpt-results.md) and refuses to drop a pass without `--allow-lost`.
- CI runs the list in one job, on PHP 8.4. The runner's own tests run on every PHP version.
- Any warning makes a test unsupported, also one that the test asks for. Of the 955 tests, 55 are
  unsupported with "Ignored invalid value" as the first warning. 15 of those give a value that CSS
  calls invalid, such as a negative padding or `a.6px`, to see it ignored; Papyrus may well be right
  there, but the runner cannot tell that warning from one for a missing feature.

## Alternatives

| Option | Why not |
|---|---|
| Compare display lists | Equal pictures have unequal lists: two boxes or one, a fill or an image |
| The comparer of `tests/Visual` | It needs `gd` and allows differences that hide a moved edge in a reftest |
| Compare one pixel per CSS pixel, exactly | About 200 of the candidates failed only through how `pdftoppm` rounds |
| All candidates in the repository | About 20 MB and several minutes per CI job; they can be run from a clone |
| Choose tests that pass | The rate would mean nothing |

## Consequences

- A change that moves something by a CSS pixel in these tests is noticed. A move of less is not.
- A line or gap thinner than a CSS pixel, such as a seam of 0.5 px, is not seen.
- Unsupported is strict: one ignored declaration that does not matter still denies the pass.
- Some passes prove little: 41 of 289 also hold without the test's own CSS. `--update` counts them.
- Between a merge and the next update the list can be behind, and a test that began to pass is not
  yet guarded.
- What Papyrus ignores without a warning (screen-only properties) can give an undeserved pass if
  a test is about it.
- The rate counts a sample of chosen areas. It tracks Papyrus over time and says nothing about how
  Papyrus compares with a browser.

To test more, clone WPT as `tools/wpt-import.php` describes and run it with `--all`, then
`php tools/wpt.php --root=<clone> --tests=<that list>`.
