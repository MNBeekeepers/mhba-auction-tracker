# MHBA Auction Tracker

Project reference: @docs/development.md

## Workflow

[WORKFLOW.md](https://github.com/quilaho/dev-workflow/blob/main/WORKFLOW.md) in quilaho/dev-workflow is the process. This repo's overrides:
- **R1's Spec is release issue #1.** Its open tickets are #1's sub-issues with native blocked-by links, so `/mattpocock-skills:implement-spec #1` builds them as one Spec batch. #8 (release 0.1.0) stays `ready-for-human`: the batch leaves it out, and the batch's PR doesn't close #1, which stays open until #8 ships R1. Why: R1 was planned as one release before this repo adopted the Standard, and #8 is the release itself, which only Q can do.
- **`docs/PRD.md` is the Product doc, and R1's requirements live there rather than in #1.** Its **Role** line says how R2 onward's requirements move from it into Spec issues. Why: the PRD was grilled before this repo adopted the Standard's rule that a Spec lives only in its issue, and moving R1's requirements mid-release would churn a Spec that is nearly built.

## Agent skills

### Issue tracker

Issues and specs live in GitHub Issues on `MNBeekeepers/mhba-auction-tracker` (via `gh`). See `docs/agents/issue-tracker.md`.

### Triage labels

Default vocabulary: `needs-triage`, `needs-info`, `ready-for-agent`, `ready-for-human`, `wontfix`. See `docs/agents/triage-labels.md`.

### Domain docs

Single-context: `GLOSSARY.md` + `docs/adr/` at the repo root, created lazily. See `docs/agents/domain.md`.
