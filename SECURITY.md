# Security policy

## Reporting a vulnerability
Please **do not open a public issue** for security problems.

- Preferred: GitHub private vulnerability reporting: the repository's **Security** tab, then
  **Report a vulnerability**.
- Or email: <security@your-domain.example> <(PGP key: https://your-domain.example/pgp.txt)>.
- Languages: English, Bahasa Melayu.

Please include what you found, where (URL, endpoint, file), how to reproduce it, and the impact
you expect. Do not access or change other people's data beyond what is needed to show the issue.

## What to expect
| Step | Target |
|---|---|
| Acknowledgement | within 3 working days |
| First assessment (severity, affected versions) | within 10 working days |
| Fix or mitigation | per our SLA: 72 hours to 90 days depending on severity |
| Public advisory | when a fix is released, agreed with you; at most 90 days by default |

We credit reporters in the advisory unless you ask us not to.

## Supported versions
| Version | Supported |
|---|---|
| latest release on `main` | yes |
| older releases | no |
<If you ship installable software in the EU, state the support period end date here (EU CRA).>

## Safe harbour
We will not pursue legal action against good-faith research that follows this policy: no
privacy violations, no service degradation, no data destruction, and reports sent to us first.

## Scope
In scope: this repository and <https://your-domain.example>. Out of scope: third-party services we
use (report to them), denial-of-service tests, social engineering, physical attacks.

The same contact is published at `/.well-known/security.txt` (RFC 9116).
