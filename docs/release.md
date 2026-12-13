# Release

Each release gets its own number: a `vX.Y.Z` tag on the merge commit of a pull request whose last
commit renames `## [Unreleased]` to `## [X.Y.Z] - <date>`, with `vX.Y.Z-rc.N` first where a release
wants a trial.

A tag is never moved, deleted or reused once pushed, because Composer and every consumer's cache keep
what it first pointed at; the next change gets the next number. `release.yml` builds the GitHub
release body from the CHANGELOG section matching the tag, so a tag with no section fails, and passes
`--draft=false` so a release that was reverted to a draft by a tag delete is published again.

Releases follow the weekly train: merges until Friday 18:00 (America/New_York), review of the
release candidate from Saturday to Monday, the reviewed commit tagged on Tuesday.

---

[← Docs index](../README.md#documentation)
