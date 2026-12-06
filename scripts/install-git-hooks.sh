#!/usr/bin/env bash
# Point this repo at the version-controlled hooks in .githooks/
set -euo pipefail

ROOT="$(git rev-parse --show-toplevel)"
cd "$ROOT"

git config core.hooksPath .githooks
chmod +x .githooks/pre-push .githooks/prepare-commit-msg scripts/hooks/docker-checks.sh

echo "Git hooks installed (core.hooksPath=.githooks)"
echo "  pre-push → CI-Checks lokal (ESLint, Vitest, Build, Locales, PHPUnit-Unit-Tests, PHPStan; Integrationstests in der CI oder mit EMATCHEF_HOOK_FULL=1; kein Playwright)"
echo "  prepare-commit-msg → Metadaten-Trailer (Co-Author, Made-with, Generated-by) filtern"
