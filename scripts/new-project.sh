#!/usr/bin/env bash
set -euo pipefail

usage() {
    cat <<'HELP'
Usage: scripts/new-project.sh [--parent DIR] [--install] [--dry-run] NAME ["DESCRIPTION"]

Create NAME under an existing DIR (the current directory by default).
Use a lowercase name of 1–27 characters starting with a letter. Hyphens may
separate letters and digits. The name skel is reserved for the skeleton.

--install  Install the locked Composer and npm dependencies after generation.
--dry-run  Show the destination, schema names, and installation plan without writing.
HELP
}

fail() {
    printf 'new-project: %s\n' "$1" >&2
    exit 1
}

parent=$PWD
install=false
dry_run=false
arguments=()
while (($#)); do
    case $1 in
        --parent)
            (($# >= 2)) || fail '--parent needs a directory.'
            parent=$2
            shift 2
            ;;
        --install) install=true; shift ;;
        --dry-run) dry_run=true; shift ;;
        --help|-h) usage; exit 0 ;;
        --) shift; arguments+=("$@"); break ;;
        -*) fail "Unknown option $1. See --help." ;;
        *) arguments+=("$1"); shift ;;
    esac
done

(("${#arguments[@]}" >= 1 && "${#arguments[@]}" <= 2)) || { usage >&2; exit 1; }
name=${arguments[0]}
description=${arguments[1]:-PHP and MySQL application}
export LC_ALL=C
if [[ ! $name =~ ^[a-z][a-z0-9]*(-[a-z0-9]+)*$ || ${#name} -gt 27 || $name == skel ]]; then
    fail 'Use a valid project name. See --help.'
fi
[[ ! $description =~ [[:cntrl:]] ]] || fail 'The description must be a single line of text.'
[[ -n $parent ]] || fail '--parent needs a directory.'
parent=$(cd -- "$parent" 2>/dev/null && pwd -P) || fail 'The parent directory must already exist.'
target="${parent%/}/$name"
[[ ! -e $target && ! -L $target ]] || fail "Destination already exists: $target"

database_prefix=${name//-/_}
printf 'Project directory: %s\nDevelopment database and account: %s_dev\nTest database and account: %s_test\nInstall dependencies: %s\n' \
    "$target" "$database_prefix" "$database_prefix" "$install"

if $dry_run; then
    printf 'Dry run. No files or databases were created.\n'
    exit 0
fi

for tool in php git; do
    command -v "$tool" >/dev/null || fail "$tool is required."
done
if $install; then
    for tool in composer node npm; do
        command -v "$tool" >/dev/null || fail "$tool is required with --install."
    done
fi

source_root=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd -P)
staging=$(mktemp -d -- "${parent%/}/.skel-new-project.XXXXXXXX")
cleanup() {
    if [[ -n $staging ]]; then
        rm -rf -- "$staging"
    fi
}
trap cleanup EXIT
trap 'exit 130' INT
trap 'exit 143' TERM

php "$source_root/scripts/configure-new-project.php" "$source_root" "$staging" "$name" "$description"
# Git used by the parent project may have exported repository-local paths.
git_local_variables=$(git rev-parse --local-env-vars)
while IFS= read -r variable; do
    unset "$variable"
done <<< "$git_local_variables"
git -C "$staging" init --quiet --template= --initial-branch=main

# Publish the finished directory without replacing a destination created during generation.
mv -T --no-clobber -- "$staging" "$target"
[[ ! -e $staging ]] || fail "Destination appeared during generation: $target"
staging=

printf 'Created %s\n' "$target"
if $install; then
    if ! (cd -- "$target" && composer install --no-interaction && npm ci); then
        fail 'The project was created. Retry composer install and npm ci from its directory.'
    fi
else
    printf 'Install dependencies with composer install and npm ci from the project directory.\n'
fi
printf 'See the generated README for local setup and manual MySQL provisioning.\n'
