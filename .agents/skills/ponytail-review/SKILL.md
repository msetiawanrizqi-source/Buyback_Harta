---
name: ponytail-review
description: >-
  Strict code review focused exclusively on eliminating over-engineering, bloat,
  unneeded dependencies, reinvented standard libraries, and speculative abstractions (YAGNI).
  Use when asked to review PRs, diffs, or code for simplicity or bloat.
---

# Ponytail Review

Review strictly for over-engineering and complexity reduction. Ignore purely stylistic nitpicks; hunt down bloat.

## Finding Tags
- `delete`: Dead code, unused configurations, or speculative features.
- `stdlib`: Reinvented utilities that PHP or Laravel standard features already provide.
- `native`: Redundant code doing what native platform/runtime features already handle.
- `yagni`: Abstractions, wrappers, or indirection with only a single implementation or caller.
- `shrink`: Complex logic that can achieve the exact same result in far fewer lines.

## Review Format
For each finding:
`L<line>: <tag> <what to cut>. <replacement/justification>.`

Conclude with:
`net: -<N> lines possible` (or `Lean already. Ship.` if no bloat found).
