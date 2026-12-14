"""TI / threat / risk coverage check for specs/001-core/TASKS.md. Args: repo root."""
import re
import sys
from pathlib import Path

root = Path(sys.argv[1])
spec = (root / "specs/001-core/SPEC.md").read_text(encoding="utf-8")
threats = (root / "specs/001-core/THREATS.md").read_text(encoding="utf-8")
risks = (root / "docs/risk/risk-register.yaml").read_text(encoding="utf-8")
tasks = (root / "specs/001-core/TASKS.md").read_text(encoding="utf-8")

def line(prefix):
    m = re.search(rf"^{prefix}: (.*)$", tasks, re.M)
    if not m:
        sys.exit(f"no {prefix} line")
    return m.group(1)

def entries(text, id_re):
    """Split 'ID T1 T2, ID2 T3' into {id: text}."""
    out = {}
    for m in re.finditer(rf"({id_re})\s+(.*?)(?=,\s*(?:{id_re})\s|$)", text):
        out[m.group(1)] = m.group(2)
    return out

task_ids = set(re.findall(r"^- \[ \] (?:~~)?\*\*(T\d+[a-z]?)\b", tasks, re.M))
num = lambda t: int(re.match(r"T(\d+)", t).group(1))

def refs(text):
    found = set()
    for a, b in re.findall(r"(?<![-\w])(T\d+[a-z]?)-(T\d+[a-z]?)\b", text):
        found |= {t for t in task_ids if num(a) <= num(t) <= num(b)}
        found |= {a, b}
    found |= set(re.findall(r"(?<![-\w])(T\d+[a-z]?)\b", text))
    return found

problems = []

spec_ids = set(re.findall(r"\*\*(TI-\d\d(?:\.\d)?)\*\*", spec))
cov = entries(line("Coverage"), r"TI-\d\d(?:\.\d)?")
for i in sorted(spec_ids):
    subs = [s for s in spec_ids if s.startswith(i + ".")]
    if i not in cov and not (subs and all(s in cov for s in subs)):
        problems.append(f"Coverage: {i} has no task")

threat_ids = set(re.findall(r"\b(001-[TP]\d+)\b", threats))
thr = entries(line("Threats"), r"001-[TP]\d+")
problems += [f"Threats: {i} has no task" for i in sorted(threat_ids - thr.keys())]
problems += [f"Threats: {i} not in THREATS.md" for i in sorted(thr.keys() - threat_ids)]

risk_ids = set(re.findall(r"^\s*- id: (R-\d+)", risks, re.M))
rk = entries(line("Risks"), r"R-\d+")
problems += [f"Risks: {i} not in the register" for i in sorted(rk.keys() - risk_ids)]
uncovered_risks = sorted(risk_ids - rk.keys(), key=lambda r: int(r[2:]))

for name in ("Coverage", "Threats", "Risks"):
    for t in sorted(refs(line(name)) - task_ids):
        problems.append(f"{name}: names {t}, which is not a task")

# Every AC a task heading lists must also be in the Coverage line for that task.
for m in re.finditer(r"^- \[ \] \*\*(T\d+[a-z]?)\b.*?ACs: ([^\n]*)", tasks, re.M):
    t, acs = m.group(1), m.group(2)
    for ac in set(re.findall(r"\b(TI-\d\d(?:\.\d)?)\b", re.sub(r"\(schema[^)]*\)", "", acs.split("(depends")[0]))):
        if ac in cov and t not in refs(cov[ac]) and "each connector" not in cov[ac]:
            problems.append(f"{t} lists {ac} but the Coverage line does not name {t}")

print(f"tasks: {len(task_ids)}, SPEC ACs: {len(spec_ids)}, threats: {len(threat_ids)}, "
      f"risks in register: {len(risk_ids)} (not in Risks line: {', '.join(uncovered_risks) or 'none'})")
print("\n".join(problems) if problems else "coverage: OK")
sys.exit(1 if problems else 0)
