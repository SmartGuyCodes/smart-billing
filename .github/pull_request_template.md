## What this changes

<!-- What and why, in a few sentences. Link the issue: "Fixes #123". -->

## Checklist

- [ ] `vendor/bin/pest` passes, and a test covers the change (it fails without the change)
- [ ] Docs updated: the relevant page in `docs/`, and `README.md` if needed (`DocsCoverageTest` checks routes, config, events and links)
- [ ] An entry under **Unreleased** in `docs/changelog.md`
- [ ] If this fixes a known limitation, it's removed from `docs/known-limitations.md`
- [ ] No credentials, real phone numbers or customer data in code, tests or logs
- [ ] Money and webhooks: amounts come from the server, callbacks match by a non-null id, and repeated callbacks change nothing
