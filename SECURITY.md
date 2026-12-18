# Security Policy

Smart Billing moves money, so security reports get priority over everything else.

## Supported versions

Security fixes go into the latest release and the `main` branch. Before 1.0, only the newest `0.x` release is supported: please upgrade before reporting.

## Reporting a vulnerability

**Please don't open a public issue, pull request or discussion for a vulnerability.**

Report it privately, in one of these ways:

1. **GitHub:** open the repository's **Security** tab and choose **Report a vulnerability**.
2. **Email:** write to smartguycodes@gmail.com with "Security" in the subject.

Please include:

- what an attacker can do, and what they need first (a signed-in account, a known checkout id, …)
- the steps to reproduce, or a proof of concept
- the version or commit you tested, and whether you used the Daraja sandbox or production
- any fix you'd suggest

Don't send real customer data, phone numbers or credentials. Sandbox data is enough.

## What happens next

1. You get a reply confirming the report, normally within a few working days.
2. The maintainer confirms the issue and works on a fix, keeping you updated.
3. The fix is released, and a GitHub security advisory describes the issue. You're credited there unless you'd rather not be.

Please give the maintainer a reasonable time to release a fix before you talk about the issue publicly.

## Already known

Gaps listed in [Known Limitations](docs/known-limitations.md), such as unverified webhooks, are already public, with workarounds. You don't need to report them, but ideas and fixes for them are very welcome as normal issues or pull requests.

## Good faith

If you research security in good faith, stick to your own accounts and the Daraja sandbox, and report what you find privately, the maintainer won't take action against you. Never test against other people's production systems or real payments.

## Running Smart Billing safely

- Restrict `/api/billing/webhooks/*` to Safaricom's IP addresses until webhook verification is added.
- Keep `billing.admin` in `BILLING_DASHBOARD_MIDDLEWARE`.
- Keep M-Pesa credentials in `.env` or a secrets manager, never in git.
- Treat `storage/logs/billing.log` as personal data: it contains customers' phone numbers.

See [Going Live](docs/going-live.md) for the full checklist.
