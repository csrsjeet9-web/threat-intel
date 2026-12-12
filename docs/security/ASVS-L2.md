# OWASP ASVS 5.0.0 Level 1 + 2 checklist, annotated for Laravel 13 (Livewire starter kit)

Source: OWASP Application Security Verification Standard 5.0.0 (May 2025), CC BY-SA 4.0,
https://github.com/OWASP/ASVS (tag `v5.0.0_release`, `5.0/docs_en/..._5.0.0_en.csv`).
This page keeps the official requirement IDs and levels; the one-line summaries are our own
shortened paraphrases, not the standard's text. **Read the official requirement before you
sign one off.** IDs changed from 4.0.3, so do not reuse old IDs.

Covers all 210 L1/L2 requirements except chapters V9 (self-contained tokens, 7), V10 (OAuth/OIDC, 29)
and V17 (WebRTC, 7): see the end of the file.

**Cover** column (how it is usually met in this stack; confirm per app):
- `FW` Laravel / starter kit does it by default. Check it is not switched off.
- `KIT` A kit rule, arch test, hook or CI job enforces or checks it.
- `FEAT` Needs per-feature code and a Pest test. List the ID in SPEC.md when the feature touches it.
- `CONF` Production configuration (web server, host, `.env`, Supabase). Check in D1 / RELEASE-CHECKLIST.
- `DOC` A document must exist (which file is named).
- `N/A?` Not used by a typical app on this stack; mark N/A in the Status column only if that is true for yours.

Status: `met` / `partly` / `gap` (risk ID) / `N/A`. Fill it in once per app (stage 0) and update at each release.

## V1 Encoding and Sanitization
| ID | L | Requirement (our words) | Laravel / kit notes | Cover | Status |
|---|---|---|---|---|---|
| V1.1.1 | 2 | Decode input to canonical form once, before validation | Framework decodes requests once; never `urldecode()` again after validation | FW | |
| V1.1.2 | 2 | Encode/escape at the point of output, for the target interpreter | Blade `{{ }}`, Alpine `x-text`, query bindings | FW | |
| V1.2.1 | 1 | Output encoding fits the context (HTML, attribute, XML...) | Blade `{{ }}` / Alpine `x-text` escape; `{!! !!}` and `x-html` only for sanitised HTML (rules/blade.md, rules/frontend.md) | FW KIT | |
| V1.2.2 | 1 | Untrusted data in URLs is encoded for its context | Use `route()`, `url()`, `http_build_query`; no string-built URLs in Blade or Alpine | FW | |
| V1.2.3 | 1 | Encode data placed in JavaScript/JSON | In Blade and Alpine attributes use `Js::from()` / `@js`; never echo raw values into `<script>` or `x-data` | FW | |
| V1.2.4 | 1 | Database queries are parameterised | Eloquent/query builder bind values; raw SQL only with bindings (rules/php-laravel.md, Semgrep) | FW KIT | |
| V1.2.5 | 1 | OS commands cannot be injected | `Process::run([...])` with an argument array; arch security preset bans `exec`/`shell_exec` | KIT | |
| V1.2.6 | 2 | LDAP queries are injection-safe | Only if you use LDAP | N/A? | |
| V1.2.7 | 2 | XPath queries are parameterised | Only if you use XPath | N/A? | |
| V1.2.8 | 2 | LaTeX processors run without shell escape | Only if you render LaTeX | N/A? | |
| V1.2.9 | 2 | User input in regular expressions is escaped | `preg_quote($input, '/')` | FEAT | |
| V1.3.1 | 1 | Rich-text HTML from users is sanitised with a maintained library | e.g. `symfony/html-sanitizer` before storing or rendering | FEAT | |
| V1.3.2 | 1 | No `eval()` or dynamic code execution on input | Arch security preset bans `eval`, `create_function`, `assert` | KIT | |
| V1.3.3 | 2 | Data sent to a dangerous context is reduced to safe characters first | e.g. file names, shell-adjacent values | FEAT | |
| V1.3.4 | 2 | User SVGs are sanitised or rejected | Exclude `svg` from upload mimes unless sanitised | FEAT | |
| V1.3.5 | 2 | User Markdown/CSS/template content is sanitised | `Str::markdown($s, ['html_input' => 'strip', 'allow_unsafe_links' => false])` | FEAT | |
| V1.3.6 | 2 | Server-side requests to user-supplied URLs use an allowlist (SSRF) | `Http::` calls only to configured hosts; validate scheme/host/port | FEAT | |
| V1.3.7 | 2 | Templates are never built from user input | Never `Blade::render($userString)` | KIT FEAT | |
| V1.3.8 | 2 | JNDI input is sanitised | Java only | N/A? | |
| V1.3.9 | 2 | Data sent to memcache is sanitised | Only if user input forms cache keys on a memcached store | N/A? | |
| V1.3.10 | 2 | Format strings cannot be abused | Never pass user input as the `sprintf` format | FEAT | |
| V1.3.11 | 2 | Mail headers cannot be injected | Symfony Mailer validates addresses and headers | FW | |
| V1.4.1 | 2 | Memory-safe string and buffer handling | PHP and JS are memory-safe; applies to native extensions you write | N/A? | |
| V1.4.2 | 2 | Integer overflow is prevented | Validate ranges (`integer|between:`), money as integer cents | FEAT | |
| V1.4.3 | 2 | Memory and resources are released | Native code only | N/A? | |
| V1.5.1 | 1 | XML parsers have external entities disabled | PHP 8 libxml defaults; never pass `LIBXML_NOENT` | FW | |
| V1.5.2 | 2 | Untrusted data is never deserialised into arbitrary objects | Arch preset bans `unserialize`; use JSON | KIT | |

## V2 Validation and Business Logic
| ID | L | Requirement (our words) | Laravel / kit notes | Cover | Status |
|---|---|---|---|---|---|
| V2.1.1 | 1 | Validation rules for each data item are documented | SPEC "Validation and limits" table | DOC | |
| V2.1.2 | 2 | Rules for combinations of fields are documented | SPEC validation table, cross-field rules | DOC | |
| V2.1.3 | 2 | Business limits (per user and global) are documented | SPEC "Validation and limits" | DOC | |
| V2.2.1 | 1 | Input is validated against expected values (allowlist) | Form Requests; `$request->validated()` only (rules/php-laravel.md) | KIT FEAT | |
| V2.2.2 | 1 | Validation happens on the server, not only in the browser | Form Requests / Livewire `#[Validate]` or `$this->validate()`; Alpine checks are UX only | KIT | |
| V2.2.3 | 2 | Related fields are checked for consistency | `after:`, `required_if`, closures in Form Requests | FEAT | |
| V2.3.1 | 1 | Multi-step flows cannot be skipped or reordered | Server-side state per step; test skipping a step | FEAT | |
| V2.3.2 | 2 | Documented business limits are enforced | Tests per limit | FEAT | |
| V2.3.3 | 2 | Business operations are all-or-nothing | `DB::transaction()` | FEAT | |
| V2.3.4 | 2 | Limited resources cannot be double-booked | `lockForUpdate()` inside a transaction, unique indexes | FEAT | |
| V2.4.1 | 2 | Anti-automation on costly or abusable functions | `throttle:` middleware / `RateLimiter::for()` | FEAT | |

## V3 Web Frontend Security
| ID | L | Requirement (our words) | Laravel / kit notes | Cover | Status |
|---|---|---|---|---|---|
| V3.2.1 | 1 | Browsers cannot render responses in the wrong context | Correct `Content-Type`, `nosniff`, downloads with `Content-Disposition` | FW CONF | |
| V3.2.2 | 1 | Text is rendered as text, not HTML | `{{ }}` and `x-text`; no `{!! !!}` or `x-html` on user data (rules/frontend.md) | FW KIT | |
| V3.3.1 | 1 | Cookies are `Secure` (and use a `__Secure-`/`__Host-` prefix) | `SESSION_SECURE_COOKIE=true` in production | CONF | |
| V3.3.2 | 2 | Each cookie's SameSite value fits its purpose | `config/session.php` `same_site` (`lax` default) | FW CONF | |
| V3.3.3 | 2 | Cookies use the `__Host-` prefix unless shared | `SESSION_COOKIE=__Host-<app>-session` with Secure, path `/`, no domain | CONF | |
| V3.3.4 | 2 | Cookies not needed by scripts are `HttpOnly` | Session cookie is HttpOnly by default; `XSRF-TOKEN` is readable on purpose | FW | |
| V3.4.1 | 1 | HSTS header on every response | Web server or a headers middleware | CONF | |
| V3.4.2 | 1 | CORS origin is fixed or checked against an allowlist | `config/cors.php` `allowed_origins`; never `*` with credentials | FW CONF | |
| V3.4.3 | 2 | Content-Security-Policy restricts what the page may load | Headers middleware; `Vite::useCspNonce()` for Vite scripts; Livewire/Alpine need the CSP-safe Alpine build or a nonce (check before tightening) | CONF FEAT | |
| V3.4.4 | 2 | `X-Content-Type-Options: nosniff` on all responses | Web server or middleware | CONF | |
| V3.4.5 | 2 | A Referrer-Policy limits leakage | e.g. `strict-origin-when-cross-origin` | CONF | |
| V3.4.6 | 2 | CSP `frame-ancestors` on every response (clickjacking) | Headers middleware | CONF | |
| V3.5.1 | 1 | Cross-site requests to sensitive functions are blocked (CSRF) | `web` group CSRF middleware; Livewire sends the CSRF token with every request; no broad `except` | FW | |
| V3.5.2 | 1 | If CORS preflight is the defence, it cannot be bypassed | Only for JSON APIs called cross-origin | N/A? | |
| V3.5.3 | 1 | Sensitive actions use POST/PUT/PATCH/DELETE, not GET | Route definitions; test that GET does nothing | FEAT | |
| V3.5.4 | 2 | Separate apps live on separate hostnames | Admin or user-content on its own host if needed | CONF | |
| V3.5.5 | 2 | `postMessage` checks origin and message format | Only if used | FEAT | |
| V3.7.1 | 2 | Only supported client-side technologies are used | Livewire 4 / Alpine 3 kept current, no Flash/Java applets; Dependabot composer + npm | KIT | |
| V3.7.2 | 2 | Redirects to other domains go through an allowlist or warning | Validate `redirect()->away()` targets; `intended()` stays on-site | FEAT | |

## V4 API and Web Service
| ID | L | Requirement (our words) | Laravel / kit notes | Cover | Status |
|---|---|---|---|---|---|
| V4.1.1 | 1 | Every body has a matching Content-Type with charset | Laravel responses set it; custom `response()` calls must too | FW | |
| V4.1.2 | 2 | Only browser-facing endpoints redirect HTTP to HTTPS; APIs refuse plain HTTP | Web server config | CONF | |
| V4.1.3 | 2 | Headers set by proxies cannot be spoofed by clients | `TrustProxies` only for your load balancer's IPs | CONF | |
| V4.2.1 | 2 | All components agree on HTTP message boundaries (no smuggling) | Up-to-date web server / proxy | CONF | |
| V4.3.1 | 2 | GraphQL query cost/depth is limited | Only if you add GraphQL | N/A? | |
| V4.3.2 | 2 | GraphQL introspection is off in production | Only if you add GraphQL | N/A? | |
| V4.4.1 | 1 | WebSockets use WSS | Reverb/Pusher over TLS, if used | CONF | |
| V4.4.2 | 2 | WebSocket handshake checks Origin | Reverb `allowed_origins`, if used | CONF | |
| V4.4.3 | 2 | Dedicated WebSocket tokens meet session-token rules | Broadcasting auth, if used | FEAT | |
| V4.4.4 | 2 | WebSocket tokens come from the authenticated HTTPS session | `/broadcasting/auth` behind `auth` | FW | |

## V5 File Handling
| ID | L | Requirement (our words) | Laravel / kit notes | Cover | Status |
|---|---|---|---|---|---|
| V5.1.1 | 2 | Allowed types, extensions and sizes per upload are documented | SPEC "Validation and limits" | DOC | |
| V5.2.1 | 1 | Upload size is limited to what the app can handle | `max:` rule + `upload_max_filesize`/`post_max_size` | FEAT CONF | |
| V5.2.2 | 1 | Extension and content type are checked against an allowlist | `mimes:` / `mimetypes:` / `File::types()` | FEAT | |
| V5.2.3 | 2 | Archives are checked for unpacked size and file count | Only if you unpack archives | FEAT | |
| V5.3.1 | 1 | Uploaded files are never executed by the server | Store on the private `local` disk (`storage/app/private`), not `public/` | FEAT | |
| V5.3.2 | 1 | File paths come from generated names, not user input | `store()` generates names; no user paths (traversal) | FW FEAT | |
| V5.4.1 | 2 | User file names are ignored or validated; download name set by the app | `Storage::download($path, $safeName)` | FEAT | |
| V5.4.2 | 2 | Served file names are encoded (RFC 6266) | Symfony `HeaderUtils` via `download()` | FW | |
| V5.4.3 | 2 | Files from untrusted sources are virus-scanned | ClamAV or a provider scan, if users share files | FEAT CONF | |

## V6 Authentication
| ID | L | Requirement (our words) | Laravel / kit notes | Cover | Status |
|---|---|---|---|---|---|
| V6.1.1 | 1 | Brute-force and credential-stuffing defences are documented | APPLICABILITY.md or THREAT-MODEL.md: Fortify throttling, 2FA | DOC | |
| V6.1.2 | 2 | A list of context-specific banned words is documented | App name, company name, etc. | DOC | |
| V6.1.3 | 2 | All authentication pathways are documented with their controls | Password, 2FA, password reset, API tokens | DOC | |
| V6.2.1 | 1 | Passwords at least 8 characters (15 recommended) | `Password::defaults()` in AppServiceProvider: set `min(12)` or more | FW CONF | |
| V6.2.2 | 1 | Users can change their password | Starter kit settings page | FW | |
| V6.2.3 | 1 | Changing a password needs the current one | Starter kit `current_password` rule | FW | |
| V6.2.4 | 1 | New passwords are checked against common passwords (top 3000+) | `Password::...->uncompromised()` (sends a hash prefix to HIBP: record in SUPPLIERS.md) | CONF | |
| V6.2.5 | 1 | No composition rules (no forced symbols/digits) | Do not add `mixedCase()/symbols()` | FW | |
| V6.2.6 | 1 | Password fields are masked (show/hide toggle allowed) | Starter kit inputs `type="password"` | FW | |
| V6.2.7 | 1 | Paste and password managers work | Do not block paste; correct `autocomplete` attributes | FW | |
| V6.2.8 | 1 | The password is checked exactly as typed (no truncation) | bcrypt uses only the first 72 bytes: prefer `HASH_DRIVER=argon2id` or cap length at 72 bytes and document | CONF | |
| V6.2.9 | 2 | Passwords of 64+ characters are allowed | No low `max:`; see V6.2.8 | FW | |
| V6.2.10 | 2 | No forced periodic password changes | Default | FW | |
| V6.2.11 | 2 | The banned-words list is enforced | Custom rule using the V6.1.2 list | FEAT | |
| V6.2.12 | 2 | New passwords are checked against breached-password data | `->uncompromised()` | CONF | |
| V6.3.1 | 1 | Credential stuffing and brute force are prevented as documented | Fortify login rate limiter (5/min per email+IP by default) | FW | |
| V6.3.2 | 1 | No default accounts (admin, root) | Seeders never create real default admins in production | FEAT | |
| V6.3.3 | 2 | MFA (or equivalent) is required for access | Fortify two-factor: make it required for admins at least | FW CONF | |
| V6.3.4 | 2 | No undocumented authentication pathways | Review routes (`route:list`) against V6.1.3 | DOC | |
| V6.4.1 | 1 | Generated initial passwords/codes are random and expire | `Str::password()`, signed URLs with expiry | FEAT | |
| V6.4.2 | 1 | No password hints or secret questions | Default | FW | |
| V6.4.3 | 2 | Password reset does not bypass MFA | Fortify: after reset the user still passes the 2FA challenge (test it) | FW FEAT | |
| V6.4.4 | 2 | Lost MFA factor: identity re-proved at enrolment strength | Recovery codes + support procedure | DOC FEAT | |
| V6.5.1 | 2 | Lookup secrets, OOB codes and TOTPs work only once | Recovery codes are replaced on use; check TOTP replay protection | FW FEAT | |
| V6.5.2 | 2 | Low-entropy lookup secrets are stored hashed | Fortify stores recovery codes encrypted, not hashed: assess | FEAT | |
| V6.5.3 | 2 | MFA secrets are generated with a CSPRNG | Fortify / google2fa | FW | |
| V6.5.4 | 2 | Lookup secrets and OOB codes have at least 20 bits of entropy | Fortify recovery codes | FW | |
| V6.5.5 | 2 | OOB codes and TOTPs have a defined lifetime | TOTP window config | FW | |
| V6.6.1 | 2 | SMS/phone OTP is not the only factor, offered only with care | Only if you add SMS | N/A? | |
| V6.6.2 | 2 | OOB codes are bound to the original request | Only if you add OOB/magic links | FEAT | |
| V6.6.3 | 2 | OOB codes are rate-limited | `throttle:` on the verify route | FEAT | |
| V6.8.1 | 2 | Users of several IdPs cannot be spoofed across IdPs | Socialite: key on provider + provider id, not email | N/A? | |
| V6.8.2 | 2 | Signatures on IdP assertions are always validated | Socialite / SAML library | N/A? | |
| V6.8.3 | 2 | SAML assertions are used once | Only with SAML | N/A? | |
| V6.8.4 | 2 | Required authentication strength from the IdP is checked | Only with an IdP | N/A? | |

## V7 Session Management
| ID | L | Requirement (our words) | Laravel / kit notes | Cover | Status |
|---|---|---|---|---|---|
| V7.1.1 | 2 | Idle timeout and absolute lifetime are documented | `SESSION_LIFETIME` (idle) + chosen absolute limit | DOC | |
| V7.1.2 | 2 | Allowed concurrent sessions per account are documented | | DOC | |
| V7.1.3 | 2 | Federated session systems are documented | Only with SSO | N/A? | |
| V7.2.1 | 1 | Session tokens are verified on the server | Laravel session store | FW | |
| V7.2.2 | 1 | Session tokens are dynamic, not static API keys | Laravel sessions; Sanctum tokens for APIs | FW | |
| V7.2.3 | 1 | Reference tokens are unique and CSPRNG-generated (128+ bits) | Laravel session IDs (40 random chars) | FW | |
| V7.2.4 | 1 | A new session token on login and re-authentication | `session()->regenerate()` in the starter kit login | FW | |
| V7.3.1 | 2 | Inactivity timeout enforces re-authentication | `SESSION_LIFETIME`, `expire_on_close` as decided | CONF | |
| V7.3.2 | 2 | Absolute maximum session lifetime | Not built in: middleware comparing a login timestamp in the session | FEAT | |
| V7.4.1 | 1 | Logout and expiry make the session unusable | Starter kit logout: `invalidate()` + `regenerateToken()` | FW | |
| V7.4.2 | 1 | Disabling or deleting an account ends all its sessions | Database session driver: delete the user's rows; revoke Sanctum tokens | FEAT | |
| V7.4.3 | 2 | Option to end other sessions after a credential change | `Auth::logoutOtherDevices()` | FEAT | |
| V7.4.4 | 2 | Logout is visible on every authenticated page | Starter kit user menu | FW | |
| V7.4.5 | 2 | Admins can end sessions for one or all users | Database sessions + admin action | FEAT | |
| V7.5.1 | 2 | Re-authentication before changing sensitive account attributes | `password.confirm` middleware | FW FEAT | |
| V7.5.2 | 2 | Users can see and end their active sessions | Database sessions + settings page | FEAT | |
| V7.6.1 | 2 | Session lifetime between RP and IdP behaves as documented | Only with SSO | N/A? | |
| V7.6.2 | 2 | Sessions are not created silently via the IdP | Only with SSO | N/A? | |

## V8 Authorization
| ID | L | Requirement (our words) | Laravel / kit notes | Cover | Status |
|---|---|---|---|---|---|
| V8.1.1 | 1 | Function- and data-level access rules are documented | SPEC "Permissions" table | DOC KIT | |
| V8.1.2 | 2 | Field-level read/write rules are documented | SPEC Permissions; API Resources decide fields | DOC | |
| V8.2.1 | 1 | Functions are restricted to users with explicit permission | `auth` + Gates/Policies/`can:` | KIT FEAT | |
| V8.2.2 | 1 | Each record is restricted to permitted users (IDOR) | Policies; other-user tests per spec (security-reviewer pass 1) | KIT FEAT | |
| V8.2.3 | 2 | Field-level access is restricted (BOPLA) | API Resources expose only allowed fields; Livewire public properties hold IDs or DTOs, not whole models, and are `#[Locked]` when the client must not change them; `#[Fillable]` | FEAT | |
| V8.3.1 | 1 | Authorization runs on the server, not in the UI | Policies + `$this->authorize()` in every Livewire action; `@can` hides buttons only for UX | KIT | |
| V8.4.1 | 2 | Tenants cannot affect each other | Global scopes / tenant id on every query, tested | FEAT / N/A? | |

## V11 Cryptography
| ID | L | Requirement (our words) | Laravel / kit notes | Cover | Status |
|---|---|---|---|---|---|
| V11.1.1 | 2 | Key management policy and life cycle are documented | APP_KEY rotation with `APP_PREVIOUS_KEYS`; who holds keys | DOC | |
| V11.1.2 | 2 | A cryptographic inventory (keys, algorithms, certificates) is kept | APP_KEY, hashing driver, TLS certs, Supabase CA | DOC | |
| V11.2.1 | 2 | Only industry-validated crypto implementations | OpenSSL via Laravel Encrypter, `password_hash` | FW | |
| V11.2.2 | 2 | Crypto is agile (algorithms can be swapped) | `config/app.php` cipher, `config/hashing.php` driver | FW | |
| V11.2.3 | 2 | All primitives give at least 128-bit security | AES-256, SHA-256+ | FW | |
| V11.3.1 | 1 | No ECB or weak padding | Encrypter uses CBC+HMAC or GCM | FW | |
| V11.3.2 | 1 | Only approved ciphers and modes (e.g. AES-GCM) | Consider `'cipher' => 'AES-256-GCM'` for new apps | FW CONF | |
| V11.3.3 | 2 | Encrypted data is protected against tampering | Encrypter MACs the payload (CBC) or uses GCM | FW | |
| V11.4.1 | 1 | Only approved hash functions | Arch preset bans `md5`/`sha1`; use `hash('sha256')`/HMAC | KIT | |
| V11.4.2 | 2 | Passwords use a slow password-hashing function | `Hash` (bcrypt by default, or Argon2id) | FW | |
| V11.4.3 | 2 | Integrity hashes are collision-resistant | SHA-256+ | FW | |
| V11.4.4 | 2 | Keys derived from passwords use an approved KDF with stretching | Only if you derive keys yourself | N/A? | |
| V11.5.1 | 2 | Non-guessable values come from a CSPRNG | `Str::random()`, `random_bytes()`, `random_int()`; arch preset bans `rand`/`uniqid` | KIT | |
| V11.6.1 | 2 | Approved algorithms for key generation and signatures | Only if you sign data yourself | N/A? | |

## V12 Secure Communication
| ID | L | Requirement (our words) | Laravel / kit notes | Cover | Status |
|---|---|---|---|---|---|
| V12.1.1 | 1 | Only current TLS versions (1.2, 1.3) | Web server / host | CONF | |
| V12.1.2 | 2 | Only recommended cipher suites | Web server / host | CONF | |
| V12.1.3 | 2 | mTLS client certificates are validated before use | Only with mTLS | N/A? | |
| V12.2.1 | 1 | TLS everywhere for external HTTP services, no fallback | `URL::forceScheme('https')` in production; HSTS | CONF | |
| V12.2.2 | 1 | Public services use publicly trusted certificates | Host / Let's Encrypt | CONF | |
| V12.3.1 | 2 | All inbound and outbound connections are encrypted | Supabase `DB_SSLMODE=require` at least (rules/supabase.md); SMTP TLS | KIT CONF | |
| V12.3.2 | 2 | TLS clients validate server certificates | Postgres: `sslmode=require` does **not** verify; use `verify-full` + `sslrootcert` (Supabase CA) | CONF | |
| V12.3.3 | 2 | Internal HTTP services use TLS | Only with internal services | N/A? | |
| V12.3.4 | 2 | Internal TLS uses trusted certificates | Only with internal services | N/A? | |

## V13 Configuration
| ID | L | Requirement (our words) | Laravel / kit notes | Cover | Status |
|---|---|---|---|---|---|
| V13.1.1 | 2 | All communication needs (external services) are documented | docs/security/SUPPLIERS.md + THREAT-MODEL.md data flow | DOC | |
| V13.2.1 | 2 | Backend-to-backend calls are authenticated | API keys/tokens per service, not shared | FEAT | |
| V13.2.2 | 2 | Backend connections use least-privilege accounts | Consider a dedicated Postgres role for the app instead of `postgres` | CONF | |
| V13.2.3 | 2 | No default credentials between services | Strong DB password; rotate on paste | CONF | |
| V13.2.4 | 2 | Outbound destinations are allowlisted | Config of allowed hosts for `Http::` | FEAT | |
| V13.2.5 | 2 | The server itself may only call allowlisted destinations | Host firewall / egress rules | CONF | |
| V13.3.1 | 2 | Secrets live in a secrets manager | `.env` on the server is the floor; GitHub environment secrets for CI; host vault if available | CONF | |
| V13.3.2 | 2 | Access to secrets is least-privilege | Claude cannot read `.env` (deny rules + hook); CI secrets only in `production` env | KIT CONF | |
| V13.4.1 | 1 | No `.git` or source metadata exposed | Web root is `public/` only | FW CONF | |
| V13.4.2 | 2 | Debug modes are off in production | `APP_DEBUG=false`; no Telescope/debugbar in prod | CONF | |
| V13.4.3 | 2 | No directory listings | Web server config | CONF | |
| V13.4.4 | 2 | HTTP TRACE is disabled | Web server config | CONF | |
| V13.4.5 | 2 | Internal docs and monitoring endpoints are not public | Gate Horizon/Pulse/Telescope dashboards; `/up` is fine | FEAT CONF | |

## V14 Data Protection
| ID | L | Requirement (our words) | Laravel / kit notes | Cover | Status |
|---|---|---|---|---|---|
| V14.1.1 | 2 | Sensitive data is identified and classified | docs/privacy/DPIA.md data inventory; SPEC "Data" | DOC | |
| V14.1.2 | 2 | Each protection level has documented requirements | DPIA.md (encryption, retention, logging, access) | DOC | |
| V14.2.1 | 1 | Sensitive data never goes in URLs or query strings | POST bodies; no tokens in GET params | FEAT | |
| V14.2.2 | 2 | Sensitive data is not cached by server components | `Cache-Control` on sensitive pages; no caching of personal responses | FEAT CONF | |
| V14.2.3 | 2 | Sensitive data is not sent to trackers or other untrusted parties | No analytics on authenticated pages unless in the DPIA | FEAT | |
| V14.2.4 | 2 | Encryption, retention, logging and access controls per protection level are applied | `encrypted` casts, retention jobs (`model:prune`) | FEAT | |
| V14.3.1 | 1 | Authenticated data is cleared from the browser at logout | `Clear-Site-Data` header on logout; `Cache-Control: no-store` on authenticated pages | FEAT | |
| V14.3.2 | 2 | Anti-caching headers on sensitive responses | `Cache-Control: no-store` middleware for authenticated pages | FEAT CONF | |
| V14.3.3 | 2 | No sensitive data in localStorage/sessionStorage/IndexedDB | Review Alpine/JS code (`$persist` included); session cookies only | FEAT | |

## V15 Secure Coding and Architecture
| ID | L | Requirement (our words) | Laravel / kit notes | Cover | Status |
|---|---|---|---|---|---|
| V15.1.1 | 1 | Remediation time frames for vulnerable components are documented | docs/security/VULN-MGMT.md SLA tiers | DOC KIT | |
| V15.1.2 | 2 | An SBOM of all third-party components is maintained | `security.yml` `sbom` job, `/sbom` skill | KIT | |
| V15.1.3 | 2 | Time- or resource-heavy functions are documented with their limits | SPEC "Validation and limits"; queues | DOC | |
| V15.2.1 | 1 | No component is past its remediation deadline | Dependabot, OSV, `composer/npm audit`, VULN-MGMT tracking | KIT | |
| V15.2.2 | 2 | Defences against resource exhaustion by heavy functions | Queues, timeouts, pagination, `throttle:` | FEAT | |
| V15.2.3 | 2 | Production contains only needed functionality | `composer install --no-dev`; no test/debug routes | CONF KIT | |
| V15.3.1 | 1 | Only the needed fields of an object are returned | API Resources / explicit Livewire properties and view data, never whole models | FEAT | |
| V15.3.2 | 2 | Backend HTTP calls do not follow redirects unless intended | `Http::withoutRedirecting()` for user-influenced URLs | FEAT | |
| V15.3.3 | 2 | Mass assignment is prevented | `#[Fillable]` allowlists, `validated()` (rules, security-reviewer) | KIT | |
| V15.3.4 | 2 | The client IP is taken only from trusted proxy headers | `TrustProxies` configured to your proxy only | CONF | |
| V15.3.5 | 2 | Strict types and strict comparisons | PHPStan + Larastan at the level in phpstan.neon (kit: 8; the starter kit ships 7); `===`; `declare(strict_types=1)` where the project uses it | KIT | |
| V15.3.6 | 2 | JavaScript avoids prototype pollution | Use `Map`/`Set`; CodeQL javascript-typescript in security.yml | KIT FEAT | |
| V15.3.7 | 2 | HTTP parameter pollution is handled | Validate arrays explicitly (`array`, `*.field` rules) | FEAT | |

## V16 Security Logging and Error Handling
| ID | L | Requirement (our words) | Laravel / kit notes | Cover | Status |
|---|---|---|---|---|---|
| V16.1.1 | 2 | A log inventory exists (what, where, retention, access) | docs/ops/CONTINUITY.md or a logging section in APPLICABILITY.md | DOC | |
| V16.2.1 | 2 | Log entries carry when, where, who, what | `Log::withContext(['user_id' => ...])` middleware | FEAT | |
| V16.2.2 | 2 | Clocks are synchronised; timestamps in UTC or with offset | `APP_TIMEZONE=UTC` | CONF | |
| V16.2.3 | 2 | Logs go only to documented destinations | `config/logging.php` channels match the inventory | CONF | |
| V16.2.4 | 2 | Logs are in a format the log processor can parse | JSON formatter on the production channel | CONF | |
| V16.2.5 | 2 | Sensitive data is logged only as its protection level allows | Never log passwords, tokens, full personal data | FEAT | |
| V16.3.1 | 2 | All authentication attempts are logged | Listeners on `Login`, `Failed`, `Lockout`, `PasswordReset` events | FEAT | |
| V16.3.2 | 2 | Failed authorization attempts are logged | Log 403s (exception handler or Gate `after` hook) | FEAT | |
| V16.3.3 | 2 | Documented security events and bypass attempts are logged | e.g. invalid signatures, CSRF mismatches, validation abuse | FEAT | |
| V16.3.4 | 2 | Unexpected errors and security-control failures are logged | `report()`; failed jobs; TLS failures | FW FEAT | |
| V16.4.1 | 2 | Logging encodes data to prevent log injection | Monolog JSON formatter; avoid raw newlines from input | FW CONF | |
| V16.4.2 | 2 | Logs are protected from unauthorised access and change | File permissions / log service | CONF | |
| V16.4.3 | 2 | Logs are shipped to a separate system | Log service or host's log drain | CONF | |
| V16.5.1 | 2 | Users see a generic message on unexpected errors | `APP_DEBUG=false`; custom error pages | CONF | |
| V16.5.2 | 2 | The app stays secure when external resources fail | Timeouts and retries on `Http::`; tests for provider failure (Top 10:2025 A10) | FEAT | |
| V16.5.3 | 2 | Failures never fail open | Exceptions deny, never allow; tests for the error path | FEAT | |

## Chapters not listed line by line
| Chapter | L1+L2 count | When it applies here |
|---|---|---|
| V9 Self-contained Tokens | 7 | Only if you issue or accept JWTs. Sanctum uses opaque tokens (V7 applies instead). If you add JWTs, copy the V9 rows from the official CSV. |
| V10 OAuth and OIDC | 29 | Only if the app is an OAuth client (Socialite), resource server or authorisation server (Passport). Copy the relevant V10 sections then. |
| V17 WebRTC | 7 | Only if you add WebRTC. |

Level 3-only requirements (92) are not listed. Add them only if APPLICABILITY.md claims L3.
