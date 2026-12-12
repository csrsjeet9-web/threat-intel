---
paths:
  - "tests/**"
---

# Tests

- Pest syntax (`it()`/`test()`), one behaviour per test, AC ID in the name: `it('forbids editing another user\'s note (AC-4)')`.
- Feature tests for HTTP behaviour, Unit tests for pure logic. Use factories and `RefreshDatabase`.
- Every endpoint that touches user data has a guest test and an other-user test (403 or 404).
- Assert outcomes (status, database state, validation errors), not implementation details.
- Never skip, focus or delete tests (`->skip()`, `->todo()`, `->only()`, `markTestSkipped`): a hook blocks it. If a test is wrong, say so and let the user decide.
- While `.kit-state/tests-frozen` exists, existing tests cannot be edited: change the code, not the test.
