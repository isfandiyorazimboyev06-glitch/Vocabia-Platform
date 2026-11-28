#!/usr/bin/env bash
#
# PostToolUse hook for file edits (.claude/settings.json). Approved in M0 Phase D.
#
# Formats the file Claude just edited, inside the `app` container:
#   *.php (not Blade)            -> Pint
#   *.vue *.ts *.js *.css *.json -> vp fmt (the starter kit's formatter)
#
# Never blocks: if the stack is down or formatting fails, it stays quiet and
# `make check` catches the problem later.

set -uo pipefail

command -v jq >/dev/null 2>&1 || exit 0
path=$(jq -r '.tool_input.file_path // empty' 2>/dev/null) || exit 0
[ -z "$path" ] && exit 0

project=$(realpath -m -- "${CLAUDE_PROJECT_DIR:-$(pwd)}")
abs=$(realpath -m -- "$path")
[[ $abs == "$project"/* && -f $abs ]] || exit 0
rel=${abs#"$project"/}

case $rel in
    vendor/* | node_modules/* | public/* | storage/* | bootstrap/cache/* | resources/js/actions/* | resources/js/routes/* | resources/js/wayfinder/*) exit 0 ;;
    *.blade.php) exit 0 ;;
    *.php) formatter=(vendor/bin/pint --quiet "$rel") ;;
    *.vue | *.ts | *.js | *.css | *.json) formatter=(npx --no-install vp fmt "$rel") ;;
    *) exit 0 ;;
esac

cd "$project" || exit 0
docker compose ps --status running --services 2>/dev/null | grep -qx app || exit 0
timeout 60 docker compose exec -T app "${formatter[@]}" >/dev/null 2>&1 || true
exit 0
