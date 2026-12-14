#!/usr/bin/env bash
# Push this repository to a Hugging Face Space (Docker SDK).
#
#   deploy/huggingface/push-space.sh <hf-username> [space-name]
#
# Pushes one commit holding the current HEAD, with two changes the Space needs:
#   - README.md is replaced by deploy/huggingface/README-space.md (the YAML block Hugging Face
#     reads: sdk, app_port), which would look wrong on GitHub;
#   - binary files (screenshots, icons) are left out, because Hugging Face refuses binaries in a
#     plain git push and the app doesn't need them to run.
# It works on a temporary index, so your working tree and branches don't change.
#
# The write token is read from deploy/huggingface/token.txt (git-ignored) or $HF_TOKEN, so it
# never ends up in a command line or in the shell history. Create one at
# https://huggingface.co/settings/tokens with write access to your repos.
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
index="$(mktemp)"
trap 'rm -f "$index"' EXIT
export GIT_INDEX_FILE="$index"
git read-tree HEAD
git ls-files -z | grep -zE '\.(png|jpe?g|gif|webp|ico|pdf|zip|xlsx)$' | xargs -0 -r git rm -q --cached --
readme="$(git hash-object -w deploy/huggingface/README-space.md)"
git update-index --cacheinfo "100644,$readme,README.md"
tree="$(git write-tree)"
commit="$(git -c user.email=deploy@mini-hris -c user.name=deploy commit-tree "$tree" \
    -m "Mini HRIS $(git rev-parse --short HEAD)")"
unset GIT_INDEX_FILE

echo "Pushing to https://huggingface.co/spaces/$user/$space ..."
git -c credential.helper= push -q --force "https://$user:$token@huggingface.co/spaces/$user/$space" "$commit:refs/heads/main"

echo "Done. Watch the build at https://huggingface.co/spaces/$user/$space"
echo "The site is at https://$user-$space.hf.space"
