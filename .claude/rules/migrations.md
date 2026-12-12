---
paths:
  - "database/migrations/**"
---

# Migrations

- Never edit a migration that is already committed: it may have run somewhere. Add a new migration (`php artisan make:migration`). A hook enforces this.
- Every migration has a working `down()`.
- Add indexes for columns you filter or join on, and foreign keys with an explicit `onDelete` choice.
- Do not run `migrate:fresh`, `migrate:reset`, `migrate:rollback` or `db:wipe`: they are denied. Tests use `RefreshDatabase` on the testing database.
