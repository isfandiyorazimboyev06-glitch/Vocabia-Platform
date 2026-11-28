#!/usr/bin/env bash
#
# PreToolUse hook for Bash (.claude/settings.json). Approved in M0 Phase D.
#
# Blocks shell commands that break the project's hard rules (CLAUDE.md):
#   - any Git command that changes repository state (agents never commit or push)
#   - destructive database / Docker / filesystem operations
#   - reading or writing .env files (secrets)
#   - writing to owner-only files (PRD, decisions, Claude Code safeguards)
#   - Composer / npm / PHP / Node on the host instead of inside the `app` container
#
# Exit 0 = allow (no decision), exit 2 = block; stderr is shown to Claude as the reason.
# It fails closed: if the input can't be read or parsed, the command is blocked.
# This is a best-effort guard, not a sandbox: it complements the permission rules.

set -uo pipefail

block() {
    printf 'Blocked by .claude/hooks/guard-bash.sh: %s\n' "$1" >&2
    exit 2
}

command -v jq >/dev/null 2>&1 || block "jq is not installed, so this command cannot be checked. Install jq on the host."
input=$(cat) || block "could not read the hook input."
cmd=$(jq -r '.tool_input.command // empty' <<<"$input" 2>/dev/null) || block "could not parse the hook input."
[ -z "$cmd" ] && exit 0

flat=${cmd//$'\n'/ }
lower=$(tr '[:upper:]' '[:lower:]' <<<"$flat")

# Tokens: shell operators become separators ("@@"), quotes are dropped.
tokens=$(sed -E "s/['\"\`]//g; s/(&&|\|\||[;&|()])/ @@ /g; s/\\$\(/ @@ /g" <<<"$flat")
read -r -a words <<<"$tokens"

# --- 1. Git: read-only subcommands only -------------------------------------------------
git_readonly=" status diff log show ls-files ls-tree check-ignore blame rev-parse describe shortlog grep cat-file count-objects for-each-ref show-ref ls-remote help version "
n=${#words[@]}
for ((i = 0; i < n; i++)); do
    w=${words[i]}
    [[ $w == git || $w == */git ]] || continue
    j=$((i + 1))
    # Skip global options: -C <path>, -c <k=v>, --no-pager, --git-dir=..., -P, etc.
    while ((j < n)); do
        case ${words[j]} in
            -C | -c) j=$((j + 2)) ;;
            -*) j=$((j + 1)) ;;
            *) break ;;
        esac
    done
    sub=${words[j]:-}
    arg=${words[j + 1]:-}
    [[ $arg == @@ ]] && arg=""
    [[ -z $sub || $sub == @@ ]] && continue
    [[ $git_readonly == *" $sub "* ]] && continue
    case "$sub:$arg" in
        branch: | branch:-a | branch:-r | branch:-v | branch:-vv | branch:--list | branch:--show-current) continue ;;
        remote: | remote:-v | remote:show | remote:get-url) continue ;;
        config:--get | config:--get-all | config:--get-regexp | config:--list | config:-l | config:--show-origin) continue ;;
        stash:list | stash:show | tag: | tag:-l | tag:--list | worktree:list) continue ;;
    esac
    block "'git $sub${arg:+ $arg}' changes repository state. Agents never commit, push, stage or rewrite history (CLAUDE.md). The owner handles all Git writes; report the changed files and a suggested commit message instead. Read-only Git (status, diff, log, show, ...) is allowed."
done

# --- 2. Destructive database operations ------------------------------------------------
if grep -qE 'make[[:space:]]+([^;&|]*[[:space:]])?db-reset([[:space:]]|$)' <<<"$lower"; then
    block "'make db-reset' drops every table in the development database. Only the owner runs it."
fi
if grep -qE 'migrate:(fresh|reset|refresh|rollback)|db:wipe' <<<"$lower"; then
    block "this Artisan command drops tables or data. Only the owner runs it. Use 'make migrate' for new migrations; tests use their own databases."
fi
if grep -qE '(^|[^[:alnum:]_])(drop[[:space:]]+(database|schema|table|owned)|truncate[[:space:]]+table|dropdb)([^[:alnum:]_]|$)' <<<"$lower"; then
    block "this SQL drops or truncates data. Change the schema with a migration instead."
fi

# --- 3. Destructive Docker operations --------------------------------------------------
if grep -qE 'docker[[:space:]]+(volume[[:space:]]+(rm|prune)|system[[:space:]]+prune|image[[:space:]]+prune|container[[:space:]]+(prune|rm|kill|stop)|network[[:space:]]+(rm|prune)|builder[[:space:]]+prune|rmi?[[:space:]]|kill[[:space:]]|stop[[:space:]])' <<<"$lower"; then
    block "this Docker command removes or stops containers, images or volumes, which can affect other projects on this machine. Use 'make down' / 'make up' for this project."
fi
if grep -qE 'docker[[:space:]]+compose[^;&|]*[[:space:]](down|rm)([[:space:]][^;&|]*)?[[:space:]](-[[:alpha:]]*v[[:alpha:]]*|--volumes)([[:space:]]|$)' <<<"$lower"; then
    block "removing Compose volumes deletes the development database (pgdata) and the local CA (caddy_data). Use 'make down', which keeps volumes."
fi

# --- 4. Privilege escalation ----------------------------------------------------------
if grep -qE '(^|[;&|(][[:space:]]*)sudo([[:space:]]|$)' <<<"$lower"; then
    block "sudo is not allowed. Ask the owner to run privileged commands."
fi

# --- 5. Secrets: .env files (but not .env.example) --------------------------------------
while read -r envfile; do
    [[ -z $envfile || $envfile == .env.example ]] && continue
    block "'$envfile' holds secrets and must not be read, printed or changed by agents. Use .env.example for documentation; ask the owner for any value you need."
done < <(grep -oP '(?<![\w.-])\.env(\.[\w-]+)?(?![\w.-])' <<<"$flat")

# --- 6. Recursive deletes outside /tmp --------------------------------------------------
segments=$(sed -E "s/['\"\`]//g; s/(&&|\|\||[;&|])/\n/g" <<<"$flat")
while IFS= read -r seg; do
    read -r -a sw <<<"$seg"
    ((${#sw[@]} == 0)) && continue
    first=${sw[0]}
    [[ $first == command || $first == \\rm ]] && first=${sw[1]:-}
    if [[ $first == rm || $first == */rm ]]; then
        recursive=0
        targets=()
        for t in "${sw[@]:1}"; do
            case $t in
                --recursive) recursive=1 ;;
                --*) ;;
                -*[rR]*) recursive=1 ;;
                -*) ;;
                *) targets+=("$t") ;;
            esac
        done
        if ((recursive)); then
            for t in "${targets[@]}"; do
                [[ $t == /tmp/* ]] || block "recursive delete of '$t'. Agents may only delete directories recursively under /tmp/. Ask the owner, or remove specific files instead."
            done
        fi
    fi
    if [[ $first == find ]] && grep -qE '[[:space:]](-delete|-exec[[:space:]]+rm)' <<<" $seg"; then
        [[ ${sw[1]:-} == /tmp/* ]] || block "'find ... -delete' outside /tmp/ is not allowed. Delete specific files instead."
    fi
done <<<"$segments"

# --- 7. Shell writes to owner-only files ------------------------------------------------
if grep -qE '(\.claude/(settings\.json|hooks)|docs/(decisions|product))' <<<"$lower" &&
    grep -qE '(>|(^|[[:space:]])(sed[[:space:]]+-[[:alpha:]]*i|tee|mv|cp|rm|chmod|truncate|install|ln)([[:space:]]|$)|perl[[:space:]]+-[[:alpha:]]*i)' <<<"$lower"; then
    block "the PRD, docs/decisions/ and the Claude Code safeguards (.claude/settings.json, .claude/hooks/) are owner-only. Propose the change to the owner instead."
fi

# --- 8. Toolchain only inside the app container -----------------------------------------
if ! grep -qE 'docker[[:space:]]+(compose[[:space:]]+)?(exec|run)' <<<"$lower" &&
    grep -qE '(^|[;&|(][[:space:]]*)(composer|npm|npx|pnpm|yarn|php|node|(\./)?vendor/bin/[[:alnum:]_-]+)([[:space:]]|$)' <<<"$lower"; then
    block "run Composer, npm, PHP and Node inside the app container: use 'make ...' (e.g. make artisan cmd=\"...\", make composer cmd=\"...\", make npm cmd=\"...\") or 'docker compose exec app ...'."
fi

exit 0
