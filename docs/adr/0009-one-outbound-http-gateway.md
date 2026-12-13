# ADR 0009: One outbound HTTP gateway for fetches and webhooks

Date: 2026-12-13   Status: Accepted (owner, 2026-12-13; stage 2, specs/001-core/DESIGN.md)

## Context
TI-05 requires HTTPS only, a host allowlist, response-size limits and an SSRF guard on every outbound
request; TI-32.4 applies the same checks to user-entered webhook URLs on save and before each
delivery. TI-13 and TI-22 forbid requests to PoCs and IOCs.

## Decision
All outbound HTTP goes through `App\Core\Http\OutboundHttp`, built on Laravel's HTTP client:
HTTPS only; allowlist per purpose (source hosts from `sources.allowed_hosts`, webhook hosts from
`webhook_allowed_hosts`); `cboxdk/laravel-ssrf` on the resolved IP with the connection pinned to that IP
(DNS rebinding); redirects refused; streamed size cap; timeouts; conditional headers; secrets redacted
from logs. An arch test forbids `Http::` elsewhere in `app/`.

## Consequences
One place to test and review SSRF defences. Sources that redirect must be configured with their final
URL. Slack and Telegram delivery use the same gateway, with no notification-channel packages (owner
decision 2026-12-13, DESIGN §9).

## Alternatives considered
- Checks inside each connector: easy to forget one; a single bypass is an SSRF.
