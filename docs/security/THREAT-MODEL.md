# System threat model

Owner: <name>   Last reviewed: <YYYY-MM-DD>   Method: four questions + STRIDE (LINDDUN where personal data)

Write this once per app at stage 0 and update it at stage 8 when a review or incident teaches
something new. Per-feature deltas live in `specs/NNN-slug/THREATS.md` (`/threat-model`).

## 1. What are we working on?

### Data flow
```mermaid
flowchart LR
  user([Browser]) -- HTTPS --> app[Laravel 13 + Livewire]
  subgraph TB1 [Trust boundary: our server]
    app --> queue[(Queue / jobs)]
    app --> cache[(Cache / sessions)]
  end
  app -- TLS, session pooler 5432 --> db[(Supabase Postgres, schema laravel)]
  app -- HTTPS --> mail[Mail provider]
  ci[GitHub Actions] -- deploy --> app
  dev[Developer + Claude Code] -- git push --> gh[GitHub]
  gh --> ci
```

### Actors
| Actor | Trust | Notes |
|---|---|---|
| Guest | none | Public pages, login, register |
| User | authenticated | Owns their own records |
| Admin | elevated | <who, how granted> |
| Developer + Claude Code | high (repo write) | Bound by `.claude/settings.json`, hooks, rulesets |
| CI (GitHub Actions) | high | Least-privilege `permissions:` per job; secrets only in `production` environment |
| Suppliers | external | docs/security/SUPPLIERS.md |

### Assets
| Asset | Where | Classification |
|---|---|---|
| User accounts and password hashes | db `laravel.users` | confidential |
| Sessions, remember tokens | db / cache | secret |
| Business records | db | <confidential / personal data> |
| APP_KEY, DB password, API keys | `.env`, GitHub environment secrets | secret |
| Source code, workflows | GitHub | internal / public |
| Backups | <location> | as source data |

### Trust boundaries
1. Browser to app (internet).
2. App to Supabase (managed cloud, other region possible: PDPA transfer).
3. Developer machine and AI provider (code and prompts leave the machine).
4. GitHub and CI (supply chain: actions, packages).

## 2. What can go wrong? (STRIDE per element)
| ID | Element | STRIDE | Threat | L (1-5) | I (1-5) | Mitigation | AC / test / ASVS | Risk ID |
|---|---|---|---|---|---|---|---|---|
| T-1 | App routes | E | User reads another user's record by changing an ID (IDOR) | 4 | 4 | Policies on every owned model | ASVS V8; feature tests per spec | |
| T-2 | Supabase | I | Laravel tables exposed through the Data API | 3 | 5 | Data API off, private schema, default grants revoked | rules/supabase.md; S2 prompt | |
| T-3 | Dev machine | I | Secret pasted into a prompt or committed | 3 | 4 | Deny rules, guard hook, gitleaks, push protection | security.yml `gitleaks` | |
| T-4 | CI | T | Compromised third-party action steals tokens | 2 | 5 | SHA-pinned actions, minimal permissions, Dependabot | actionlint; security.yml | |
| T-5 | Packages | T | Malicious or vulnerable dependency | 3 | 4 | Lockfiles, audit, OSV, dependency review, cooldown | VULN-MGMT.md | |
| T-6 | Login | S | Credential stuffing | 3 | 4 | Rate limiting, 2FA (Fortify) | ASVS V6 | |
| T-7 | Errors | I | Stack traces or PII in responses/logs | 2 | 3 | APP_DEBUG=false, log scrubbing | ASVS V16; Top 10 A10 | |

## 3. Privacy threats (LINDDUN), if personal data is processed
| Category | Applies? | Note / mitigation |
|---|---|---|
| Linking | | |
| Identifying | | |
| Non-repudiation | | |
| Detecting | | |
| Data disclosure | | |
| Unawareness | | Privacy notice, export path |
| Non-compliance | | DPIA, retention |

## 4. What are we going to do about it?
Each threat above ends in one of: an acceptance criterion (with test), an ASVS requirement in a
spec, or a risk-register entry with an owner. Leave none without a reference.

## 5. Did we do a good enough job?
| Date | Reviewer | Result | Follow-ups |
|---|---|---|---|
| | | | |
