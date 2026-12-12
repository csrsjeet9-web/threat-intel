---
name: tasks
description: Break an approved DESIGN.md into TASKS.md, a checklist of small vertical slices, each with its AC IDs, tests and files, sized for one commit.
argument-hint: "<spec folder>"
disable-model-invocation: true
---

# /tasks: slice the design into commits

Spec folder: $ARGUMENTS (if empty, read `.kit-state/active-spec`).

1. Read SPEC.md and DESIGN.md in that folder. If DESIGN.md is missing or not approved, stop.
2. Copy `specs/_template/TASKS.md` into the folder and write the tasks:
   - Each task is a vertical slice that leaves the app working and the gate green
     (for example "create note: migration + model + factory + store endpoint + tests"),
     not a horizontal layer ("all migrations").
   - Each task lists: the AC IDs it satisfies, the acceptance tests (file and test names,
     including edge cases: guest, other user, invalid input) to write first, the files it
     will touch, and how to check it by hand if relevant. A task without listed tests is not a task.
   - One task = one prompt = one commit. Aim for roughly 10 minutes of agent work (30-90 minutes
     of human-equivalent work). Split anything bigger into 2.1, 2.2, ...
   - Order by dependency. Mark tasks that could run in parallel.
   - Every AC in SPEC.md appears in at least one task. Add a final coverage line:
     `Coverage: AC-1 T1, AC-2 T1 T2, ...`
   - Every mitigation in THREATS.md and every risk-register treatment for this spec appears in a task
     (name the threat or risk ID). Add `Threats: NNN-T1 T2, ...` and `Risks: R-4 T3` lines.
   - Name the test technique where it helps (boundary values, equivalence classes, decision table,
     state transitions) so edge cases are chosen, not guessed.
3. Show the list and ask the user to approve. Next step: `/implement-task 1`.
