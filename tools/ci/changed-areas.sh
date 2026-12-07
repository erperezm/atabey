#!/bin/bash
# Decides which parts of the CI a change needs (tier 1). Prints GitHub Actions outputs:
#
#   frontend=true|false   backend=true|false   tooling=true|false
#
# Inputs, as environment variables (the workflow fills them in):
#   EVENT         pull_request or push
#   PR_BASE, PR_HEAD         the pull request's two commits
#   PUSH_BEFORE, PUSH_HEAD   the push's two commits (before is all zeros for a new branch)
#
# Rules:
#   - A change that only touches documentation (docs/, *.md) runs nothing. The exception is
#     docs/api/, which the backend tests compare with the code.
#   - The CI itself (.github/) or anything this script does not know runs everything.
#   - If the list of changed files cannot be worked out, everything runs: skipping a check
#     because of an error would be worse than running one too many.
set -uo pipefail

if [ "${EVENT:-}" = "pull_request" ]; then
  range="${PR_BASE:-}...${PR_HEAD:-}"
else
  range="${PUSH_BEFORE:-}..${PUSH_HEAD:-}"
fi

files=""
ok=1
case "$range" in
  *0000000000000000000000000000000000000000*|..*|*..) ok=0 ;;
esac
if [ "$ok" = 1 ]; then
  files="$(git diff --name-only "$range" 2> /dev/null)" || ok=0
fi

emit() { echo "frontend=$1"; echo "backend=$1"; echo "tooling=$1"; }

if [ "$ok" = 0 ] || [ -z "$files" ]; then
  # Unknown or empty difference: be safe on unknown, and do nothing on an empty one.
  if [ "$ok" = 0 ]; then emit true; else emit false; fi
  exit 0
fi

frontend=false
backend=false
tooling=false

while IFS= read -r file; do
  case "$file" in
    docs/api/*) backend=true ;;
    docs/*|*.md|LICENSE|.gitignore|.editorconfig) ;;
    frontend/*) frontend=true ;;
    backend/*) backend=true ;;
    tools/*|package.json|package-lock.json|commitlint.config.*|.husky/*|.lintstagedrc*|.prettier*) tooling=true ;;
    *) frontend=true; backend=true; tooling=true ;;  # .github/, unknown files: everything
  esac
done <<< "$files"

echo "frontend=$frontend"
echo "backend=$backend"
echo "tooling=$tooling"
