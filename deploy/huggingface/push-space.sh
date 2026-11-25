#!/usr/bin/env bash
# Push this repository to a Hugging Face Space (Docker SDK).
#
#   deploy/huggingface/push-space.sh <hf-username> [space-name]
#
# The Space's README.md must carry the YAML block Hugging Face reads (sdk, app_port), which
# would look wrong on GitHub, so this script swaps in deploy/huggingface/README-space.md on a
# throwaway branch and pushes that branch to the Space. Nothing in your working tree changes.
#
# The write token is read from deploy/huggingface/token.txt (git-ignored) or $HF_TOKEN, so it
# never ends up in a command line or in the shell history. Create one at
# https://huggingface.co/settings/tokens with "Write access to contents of all repos".
set -euo pipefail

user="${1:-}"
space="${2:-mini-hris}"
if [ -z "$user" ]; then
    echo "usage: $0 <hf-username> [space-name]" >&2
    exit 1
fi

here="$(cd "$(dirname "$0")" && pwd)"
root="$(git -C "$here" rev-parse --show-toplevel)"

token="${HF_TOKEN:-}"
if [ -z "$token" ] && [ -f "$here/token.txt" ]; then
    token="$(tr -d '[:space:]' < "$here/token.txt")"
fi
if [ -z "$token" ]; then
    echo "No token: put a Hugging Face write token in $here/token.txt or set HF_TOKEN." >&2
    exit 1
fi

cd "$root"
branch="space-deploy-$(date +%s)"
git switch -c "$branch" >/dev/null 2>&1

cp deploy/huggingface/README-space.md README.md
git add README.md
git -c user.email=deploy@mini-hris -c user.name=deploy commit -q -m "Space README" || true

echo "Pushing to https://huggingface.co/spaces/$user/$space ..."
git push -q --force "https://$user:$token@huggingface.co/spaces/$user/$space" "$branch:main"

git switch - >/dev/null 2>&1
git branch -D "$branch" >/dev/null 2>&1
echo "Done. Watch the build at https://huggingface.co/spaces/$user/$space"
echo "The site is at https://$user-$space.hf.space"
