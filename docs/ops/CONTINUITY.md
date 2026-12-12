# Continuity, backups and end of life

Owner: <name>   Last restore test: <YYYY-MM-DD>   (ISO 22301; ISO/IEC 27001 A.5.30; 12207 operation and disposal)

## 1. Targets
| | Target | Why |
|---|---|---|
| RPO (data you can afford to lose) | <7 days on the free plan; 1 day / minutes with paid backups or PITR> | |
| RTO (time to be back up) | <4 hours> | |

## 2. Backups
| What | How | Frequency | Where (off-site) | Encrypted | Retention |
|---|---|---|---|---|---|
| Supabase database | `scripts/db-backup.sh` (`supabase db dump` or `pg_dump` over the session pooler) | **weekly at least** (the Free plan has **no automatic backups**) | <encrypted cloud drive / other provider> | yes (`gpg` / `age`) | 8 weekly + 6 monthly |
| Supabase Storage objects | <`rclone` over the S3 endpoint> | weekly | | yes | |
| `.env` / secrets | password manager entry per environment | on change | password manager | yes | current + previous |
| Code | GitHub + local clones | every push | | n/a | forever |

Supabase notes: DB backups (even on paid plans) never include Storage objects. Free projects pause after
7 idle days; a paused project cannot be dumped until restored. Use a `pg_dump` client version that is
the same as or newer than the server's.

Weekly dump (you run it or schedule it in WSL with `crontab -e`; credentials from env vars, never from a file in the repo):
```bash
# ~/bin/supabase-weekly-dump.sh  (example; adapt paths)
set -euo pipefail
: "${SUPABASE_DB_URL:?set in your shell profile, e.g. postgresql://postgres.<ref>:<pw>@aws-<n>-<region>.pooler.supabase.com:5432/postgres?sslmode=require}"
out=~/backups/app-$(date +%F).dump
pg_dump --format=custom --no-owner --no-privileges --schema=laravel "$SUPABASE_DB_URL" -f "$out"
gpg --symmetric --cipher-algo AES256 "$out" && rm "$out"
# crontab: 0 3 * * 1 bash ~/bin/supabase-weekly-dump.sh >> ~/backups/dump.log 2>&1
```

## 3. Restore test (at least every 3 months, and before relying on a new backup method)
| Date | Backup used | Restored into | Steps | Time taken | Result | By |
|---|---|---|---|---|---|---|
| | | local Postgres (Sail `pgsql` or Docker) | `pg_restore --no-owner -d <local>` then `php artisan migrate:status`, app smoke test | | | |

## 4. Third-party dependencies
| Dependency | If it fails | Workaround |
|---|---|---|
| Supabase | app down | restore latest dump to another Postgres; change `DB_*` |
| GitHub | no CI, no deploy | deploy manually from a tagged local build |
| <Host> | app down | redeploy to <alternative> from the release tarball |

## 5. Retention and disposal
- Per data category: see docs/privacy/DPIA.md section 7. Scheduled deletion: `php artisan model:prune` in the scheduler.
- Backups expire on the schedule above; deleting a user does not rewrite old backups: say so in the privacy notice.

## 6. End of life
When the app is retired: announce the date (and the support-period end, if the CRA applies), export
data for customers who ask (portability), delete production data and backups after the agreed period,
revoke keys and tokens, archive the repository, close supplier accounts. Record the date here.
