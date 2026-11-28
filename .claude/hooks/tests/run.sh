#!/usr/bin/env bash
#
# Tests for the Claude Code guard hooks (M0 exit criterion). Run: make hooks-test
# Each case pipes the JSON that Claude Code sends to a hook and checks the exit code:
#   allow = 0 (no decision), block = 2.
# Requires bash and jq only (no Docker), so it also runs in CI.

set -uo pipefail

here=$(cd "$(dirname "$0")/.." && pwd)
project=$(cd "$here/../.." && pwd)
export CLAUDE_PROJECT_DIR=$project

pass=0
fail=0

check() { # expected hook tool value
    local expected=$1 hook=$2 tool=$3 value=$4 json code
    case $tool in
        Bash) json=$(jq -nc --arg v "$value" '{tool_name:"Bash",tool_input:{command:$v}}') ;;
        NotebookEdit) json=$(jq -nc --arg v "$value" '{tool_name:"NotebookEdit",tool_input:{notebook_path:$v}}') ;;
        *) json=$(jq -nc --arg t "$tool" --arg v "$value" '{tool_name:$t,tool_input:{file_path:$v}}') ;;
    esac
    "$here/$hook" <<<"$json" >/dev/null 2>&1
    code=$?
    local want=0
    [[ $expected == block ]] && want=2
    if ((code == want)); then
        pass=$((pass + 1))
    else
        fail=$((fail + 1))
        printf '  FAIL  %-5s %-15s %-12s %s   (exit %s)\n' "$expected" "$hook" "$tool" "$value" "$code"
    fi
}

bash_allow() { check allow guard-bash.sh Bash "$1"; }
bash_block() { check block guard-bash.sh Bash "$1"; }

echo "guard-bash.sh"
# Allowed: everyday work
bash_allow 'make check'
bash_allow 'make test && make test-pgsql'
bash_allow 'make migrate'
bash_allow 'make artisan cmd="route:list"'
bash_allow 'make composer cmd="require laravel/socialite"'
bash_allow 'make npm cmd="install"'
bash_allow 'docker compose exec -T app php artisan migrate:status'
bash_allow 'docker compose exec -T app bash -c "cd /tmp && composer --version"'
bash_allow 'docker compose ps'
bash_allow 'git status'
bash_allow 'git diff --stat'
bash_allow 'git --no-pager log --oneline -5'
bash_allow 'git -C . log -1'
bash_allow 'git show HEAD:README.md'
bash_allow 'git ls-files -co --exclude-standard'
bash_allow 'git check-ignore -v .env.example'
bash_allow 'git branch'
bash_allow 'git branch --show-current'
bash_allow 'git remote -v'
bash_allow 'git config --get user.name'
bash_allow 'cat .env.example'
bash_allow 'cp .env.example /tmp/example.txt'
bash_allow 'rm /tmp/probe.txt'
bash_allow 'rm -rf /tmp/claude-1000/scratch/build'
bash_allow 'rm resources/js/components/Old.vue'
bash_allow 'cat docs/decisions/open-questions-resolved.md'
bash_allow 'ls -la .claude/hooks'
bash_allow 'grep -rn "Route::" app/Modules'
bash_allow 'make down'
bash_allow 'docker compose logs app'

# Blocked: Git writes
bash_block 'git commit -m "wip"'
bash_block 'git push origin main'
bash_block 'cd /tmp && git push'
bash_block 'git -C . push'
bash_block 'sh -c "git push --force"'
bash_block 'git add .'
bash_block 'git reset --hard HEAD~1'
bash_block 'git rebase -i main'
bash_block 'git checkout -- app/'
bash_block 'git restore README.md'
bash_block 'git stash'
bash_block 'git clean -fd'
bash_block 'git branch -D feature'
bash_block 'git tag v1.0'
bash_block 'git merge feature'
bash_block 'git remote add origin https://example.com/x.git'
bash_block 'git config user.email x@example.com'
bash_block 'echo ok; git commit --amend --no-edit'
bash_block 'git status && git commit -am x'

# Blocked: destructive database
bash_block 'make db-reset'
bash_block 'make artisan cmd="migrate:fresh --seed"'
bash_block 'docker compose exec app php artisan migrate:reset'
bash_block 'docker compose exec app php artisan migrate:rollback'
bash_block 'docker compose exec app php artisan db:wipe'
bash_block 'docker compose exec db psql -U vocabia -c "DROP TABLE users"'
bash_block 'docker compose exec db psql -U vocabia -c "truncate table quizzes"'
bash_block 'docker compose exec db dropdb -U vocabia vocabia'

# Blocked: destructive Docker
bash_block 'docker compose down -v'
bash_block 'docker compose down --volumes'
bash_block 'docker compose down --remove-orphans -v'
bash_block 'docker volume rm vocabia_pgdata'
bash_block 'docker volume prune -f'
bash_block 'docker system prune -a'
bash_block 'docker rm -f blog_redis'
bash_block 'docker stop postgres_db'
bash_block 'docker rmi vocabia-app:dev'

# Blocked: privilege, secrets, deletes, owner-only files, host toolchain
bash_block 'sudo apt-get install jq'
bash_block 'cat .env'
bash_block 'grep APP_KEY .env'
bash_block 'docker compose exec app cat /var/www/html/.env'
bash_block 'cp .env.example .env'
bash_block 'cat .env.production'
bash_block 'rm -rf storage'
bash_block 'rm -r app/Modules/Voting'
bash_block 'rm -fr ./vendor'
bash_block 'rm --recursive --force node_modules'
bash_block 'find . -name "*.log" -delete'
bash_block 'echo x >> docs/decisions/open-questions-resolved.md'
bash_block 'sed -i s/a/b/ docs/product/quiz-prd-v2.pdf'
bash_block 'cp /tmp/x .claude/settings.json'
bash_block 'chmod -x .claude/hooks/guard-bash.sh'
bash_block 'composer install'
bash_block 'npm install'
bash_block 'cd app && php artisan migrate'
bash_block 'npx vp check'
bash_block 'vendor/bin/pest'

echo "guard-files.sh"
files_allow() { check allow guard-files.sh "$1" "$2"; }
files_block() { check block guard-files.sh "$1" "$2"; }
files_allow Edit "$project/app/Modules/Quizzes/Models/Quiz.php"
files_allow Write "$project/resources/js/pages/discovery/Explore.vue"
files_allow Write "$project/database/migrations/2026_12_01_000000_create_quizzes_table.php"
files_allow Edit "$project/CLAUDE.md"
files_allow Edit "$project/.env.example"
files_allow Read "$project/.env.example"
files_allow Read "$project/docs/decisions/open-questions-resolved.md"
files_allow Read "$project/docs/product/quiz-prd-v2.pdf"
files_allow Read "$project/.claude/settings.json"
files_allow Edit "$project/.claude/skills/module-feature/SKILL.md"
files_allow Edit "/tmp/claude-1000/scratch/notes.md"
files_block Read "$project/.env"
files_block Read "$project/.env.production"
files_block Edit "$project/.env"
files_block Write "$project/.env.testing"
files_block Read "/home/someone/other-project/.env"
files_block Edit "$project/docs/decisions/open-questions-resolved.md"
files_block Write "$project/docs/product/quiz-prd-v3.md"
files_block Edit "$project/.claude/settings.json"
files_block Write "$project/.claude/hooks/guard-bash.sh"
files_block Edit "$project/vendor/laravel/framework/src/Illuminate/Support/Str.php"
files_block Write "$project/node_modules/vite/index.js"
files_block Edit "$project/resources/js/routes/index.ts"
files_block Edit "$project/resources/js/actions/App/Http/Controllers/X.ts"
files_block Edit "$project/composer.lock"
files_block Write "$project/package-lock.json"
files_block Write "$project/public/build/manifest.json"
files_block Edit "$project/.git/config"
files_block Edit "$project/app/../docs/decisions/open-questions-resolved.md"
files_block NotebookEdit "$project/docs/decisions/analysis.ipynb"

echo "fail-closed"
for hook in guard-bash.sh guard-files.sh; do
    if "$here/$hook" <<<'not json' >/dev/null 2>&1; then
        fail=$((fail + 1))
        echo "  FAIL  $hook allowed malformed input"
    elif (($? == 2)); then
        pass=$((pass + 1))
    else
        fail=$((fail + 1))
        echo "  FAIL  $hook did not exit 2 on malformed input"
    fi
done

echo
echo "hooks-test: $pass passed, $fail failed"
((fail == 0))
