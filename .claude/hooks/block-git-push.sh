#!/bin/bash
# Block pushing tags. A semver tag push deploys to WordPress.org, so
# release pushes must be done manually by the user. Plain branch pushes
# (git push origin main) are allowed: they do not deploy. Changed
# 2026-12-08 at Pär's request.

INPUT=$(cat)
COMMAND=$(echo "$INPUT" | jq -r '.tool_input.command // empty')

if [[ "$COMMAND" != *"git push"* ]]; then
  exit 0
fi

# Tag flags, explicit tag refs, deletes and force pushes.
if echo "$COMMAND" | grep -Eq -- '--tags|--follow-tags|--mirror|--all|--delete|--force|(^|[[:space:]])-f([[:space:]]|$)|refs/tags/|(^|[[:space:]])tag([[:space:]]|$)|(^|[[:space:]:+])(premium/)?v?[0-9]+\.[0-9]+(\.[0-9]+)?([[:space:]]|$)'; then
  echo "Blocked: pushing tags, force pushes and deletes must be done manually by the user." >&2
  exit 2
fi

exit 0
