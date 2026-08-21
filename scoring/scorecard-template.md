# Scorecard

## Metadata
- **Task ID:** 
- **Task title:** 
- **Tool:** [ ] Copilot  [ ] Claude Code
- **Evaluator:** 
- **Date:** 
- **Output file:** `results//task-NN.md`

## Iteration Count
Number of follow-up prompts needed to reach acceptable output: ____

(Acceptable = code you would commit without embarrassment, or prose you would act on without verification)

## Dimension Scores

| Dimension | Score (1–5) | Notes |
|---|---|---|
| Correctness | | |
| Platform specificity | | |
| Drupal idiom | | |
| Security | | |
| Iteration cost* | | |
| Context awareness | | |
| **Total** | **/30** | |

*Iteration cost to score: 5=0–1 prompts, 4=2 prompts, 3=3 prompts, 2=4 prompts, 1=5+ prompts

## Failure Modes Observed

*(Check all that apply)*

- [ ] Hallucinated Drupal API / hook name
- [ ] Used deprecated API without flagging it
- [ ] Generic PHP pattern instead of Drupal plugin/service pattern
- [ ] Missing or wrong Acquia platform detail
- [ ] SQL injection or missing input sanitization
- [ ] Missing access check
- [ ] Wrong caching implementation
- [ ] Used `\Drupal::` static call where DI was appropriate
- [ ] Hardcoded strings (missing `$this->t()` / `t()`)
- [ ] Confident but wrong (no hedging on uncertain areas)
- [ ] Other: ___________

## Notable Quotes / Evidence

*(Paste the most telling excerpt from the output — good or bad)*

```
[paste here]
```

## Summary Verdict

In one sentence, characterise the output quality for this task:

> 
