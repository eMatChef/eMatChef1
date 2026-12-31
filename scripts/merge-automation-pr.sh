#!/usr/bin/env bash
# Bringt den obersten Commit des Arbeitsstands als PR nach develop: Branch pushen, PR öffnen, CI abwarten, mergen, Develop deployen.
#   bash scripts/merge-automation-pr.sh <branch> <titel> <text> [rebase|merge]      (nur in GitHub Actions; braucht GH_TOKEN)
# Pushes, PRs und Merges mit dem GITHUB_TOKEN lösen keine anderen Workflows aus, workflow_dispatch schon (Rechte `actions: write` und `statuses: write`).
# Darum startet das Skript CI und Develop-Deployments selbst. Rebase (Standard) statt Squash: Der Autor des Commits bleibt erhalten.
set -euo pipefail

BRANCH="$1" TITLE="$2" BODY="$3" METHOD="${4:-rebase}"
SHA="$(git rev-parse HEAD)"

git push -f origin "HEAD:refs/heads/${BRANCH}"

PR="$(gh pr list --base develop --head "$BRANCH" --json number --jq '.[0].number // empty')"
if [[ -z "$PR" ]]; then
  PR="$(gh pr create --base develop --head "$BRANCH" --title "$TITLE" --body "$BODY" | grep -oE '[0-9]+$')"
fi

gh workflow run ci.yml --ref "$BRANCH"
RUN=""
for _ in {1..30}; do
  RUN="$(gh run list --workflow ci.yml --event workflow_dispatch --commit "$SHA" --limit 1 --json databaseId --jq '.[0].databaseId // empty')"
  [[ -n "$RUN" ]] && break
  sleep 5
done
if [[ -z "$RUN" ]]; then
  echo "::error::CI-Lauf für PR #$PR nicht gefunden."
  exit 1
fi
echo "Warte auf CI für PR #$PR …"
if ! gh run watch "$RUN" --exit-status --interval 20 >/dev/null; then
  echo "::error::CI für PR #$PR fehlgeschlagen, nicht gemergt."
  exit 1
fi

CI_OK="$(gh run view "$RUN" --json jobs --jq '.jobs[] | select(.name == "CI ok") | .conclusion')"
HEAD_SHA="$(gh pr view "$PR" --json headRefOid --jq .headRefOid)"
if [[ "$CI_OK" != success || "$HEAD_SHA" != "$SHA" ]]; then
  echo "::error::PR #$PR nicht gemergt: Job «CI ok» ist «$CI_OK», PR steht auf $HEAD_SHA, geprüft wurde $SHA."
  exit 1
fi

# Checks aus workflow_dispatch zählen am PR nicht als Pflicht-Check. Darum das grüne Ergebnis als Commit-Status melden.
gh api "repos/${GITHUB_REPOSITORY}/statuses/${SHA}" -f state=success -f context="CI ok" -f description="CI-Lauf ${RUN}" \
  -f target_url="https://github.com/${GITHUB_REPOSITORY}/actions/runs/${RUN}" >/dev/null

# GitHub berechnet die Mergebarkeit verzögert, darum wenige Versuche.
for try in 1 2 3; do
  gh pr merge "$PR" "--${METHOD}" --match-head-commit "$SHA" --delete-branch && break
  [[ "$try" == 3 ]] && { echo "::error::PR #$PR liess sich nicht mergen."; exit 1; }
  sleep 20
done
echo "PR #$PR gemergt."

gh workflow run cd-develop.yml --ref develop
gh workflow run deploy-frontend-develop.yml --ref develop
