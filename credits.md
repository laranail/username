# Credits

## Prior art

- [`laranail/password-history`](https://github.com/laranail/password-history) is the shape this
  package follows (model, trait, store contract, state table, prune command, migration guard), and
  where a decision here differs from it, [architecture](docs/architecture.md) says why.
- [`laranail/authkit`](https://github.com/laranail/authkit) already keeps a username history of its
  own, behind `UsernameHistoryInterface`. Its reserve window, cooldown and the rule that an account's
  own earlier handles are never refused were read, and the clear-text-values reasoning is its.
- GitHub's [username changes](https://docs.github.com/en/account-and-profile/concepts/username-changes)
  documentation, for what a platform with no reserve window does to links.

## Dependencies

- None beyond `illuminate/*` and the laranail foundation (`laranail/package-tools`,
  `laranail/console`).
