#!/usr/bin/env python3
"""claude-kit risk gate (CI job "governance" in security.yml).

Reads docs/risk/risk-register.yaml and fails when:
  - a non-closed risk has review_by in the past;
  - an open/treating risk scores at or above plan.appetite without accepted_by + accepted_until;
  - accepted_until is in the past, or more than plan.max_acceptance_days ahead for scores >= 15;
  - score != likelihood * impact, or a required field is missing.
Warns while placeholder dates (2099-...) remain.
Usage: python3 .github/scripts/risk-gate.py docs/risk/risk-register.yaml
"""
import datetime as dt
import sys

import yaml

REQUIRED = ("id", "title", "type", "likelihood", "impact", "score", "treatment", "owner", "status", "review_by")


def as_date(value):
    if isinstance(value, dt.date):
        return value
    if not value:
        return None
    return dt.date.fromisoformat(str(value))


def main(path):
    with open(path, encoding="utf-8") as fh:
        doc = yaml.safe_load(fh) or {}
    plan = doc.get("plan") or {}
    appetite = int(plan.get("appetite", 12))
    max_days = int(plan.get("max_acceptance_days", 90))
    today = dt.date.today()
    errors, warnings = [], []
    for r in doc.get("risks") or []:
        rid = r.get("id", "?")
        missing = [k for k in REQUIRED if r.get(k) in (None, "")]
        if missing:
            errors.append(f"{rid}: missing {', '.join(missing)}")
            continue
        status = str(r["status"])
        if status == "closed":
            continue
        try:
            score, lik, imp = int(r["score"]), int(r["likelihood"]), int(r["impact"])
            review_by = as_date(r["review_by"])
            acc_until = as_date(r.get("accepted_until"))
        except (TypeError, ValueError) as exc:
            errors.append(f"{rid}: bad value ({exc})")
            continue
        if score != lik * imp:
            errors.append(f"{rid}: score {score} != likelihood {lik} x impact {imp}")
        if review_by and review_by.year >= 2099:
            warnings.append(f"{rid}: placeholder review_by date; set a real one")
        elif review_by and review_by < today:
            errors.append(f"{rid}: review_by {review_by} has passed")
        if status in ("open", "treating") and score >= appetite:
            if not r.get("accepted_by") or not acc_until:
                errors.append(f"{rid}: score {score} >= appetite {appetite} and not accepted (accepted_by, accepted_until)")
            elif acc_until < today:
                errors.append(f"{rid}: acceptance expired on {acc_until}")
            elif acc_until.year < 2099 and score >= 15 and (acc_until - today).days > max_days:
                errors.append(f"{rid}: score {score} accepted for more than {max_days} days")
            elif acc_until.year >= 2099:
                warnings.append(f"{rid}: placeholder accepted_until date; set a real one")
    for w in warnings:
        print(f"::warning::risk-gate: {w}")
    for e in errors:
        print(f"::error::risk-gate: {e}")
    print(f"risk-gate: {len(doc.get('risks') or [])} risk(s), {len(errors)} error(s), {len(warnings)} warning(s)")
    return 1 if errors else 0


if __name__ == "__main__":
    sys.exit(main(sys.argv[1] if len(sys.argv) > 1 else "docs/risk/risk-register.yaml"))
