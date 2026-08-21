# OpenSpec Methodology

When asked to create a spec for a Jira ticket, produce three artefacts:

## 1. proposal.md
- One-paragraph summary of the change
- Two or three alternative approaches with tradeoffs
- Recommended approach with rationale
- Open questions that must be resolved before implementation starts

## 2. design.md
- Technical design: data model, API contracts, integration points
- Implementation approach (step by step)
- Confidence score: rate each of the 6 risk dimensions 1–5 (1=low risk, 5=high risk):
  1. Scope clarity — are acceptance criteria complete and unambiguous?
  2. Technical complexity — how many systems/APIs/layers are touched?
  3. Data risk — does this touch existing production data? Migration involved?
  4. Dependency risk — are there unresolved blockers or linked open questions?
  5. Reversibility — how hard is rollback if this ships broken?
  6. Test coverage — can the outcome be automatically verified?
- ADR conflicts: list any existing architectural decisions this work might violate or extend
- Gaps in acceptance criteria: explicitly list anything missing from the ticket that would block implementation

## 3. tasks.md
- Ordered implementation task list (numbered)
- Each task: one sentence, imperative, with the relevant file/config/module named
- Dependencies between tasks noted
- Estimated relative complexity (S/M/L) per task

## Rules
- If an open question is linked and unresolved, flag it in proposal.md and do NOT proceed with design until noted
- If acceptance criteria are missing or ambiguous, list the gaps explicitly in design.md
- Score honestly — a score of 3+ on any dimension warrants a note explaining the risk
- Do not invent requirements not stated in the ticket
