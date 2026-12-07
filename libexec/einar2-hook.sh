#!/bin/sh

set -eu
IFS='
	'

if [ -z "${PKG_ROOT_DIR:-}" ]; then
    echo "err: ${0##*/} cannot be invoked directly" >&2
    exit 1
fi

run_hooks_log() {
    phase="$1"
    msg="$2"

    [ -n "$msg" ] || return 0

    if [ -t 1 ]; then
        printf ':: %s\n' "$msg"
    else
        printf '%s :: %s\n' "$phase" "$msg" >&2
    fi
}

parse_hook_field() {
    file="$1"
    section="$2"
    key="$3"
    HOOK_AWK="${PKG_LIB_DIR}/lina-hook.awk"

    awk -v hook_file="$file" \
        -v target_sec="$section" \
        -v target_key="$key" \
        -f "$HOOK_AWK"
}

run_hooks_in_dir() {
    hook_dir="$1"
    cmd="$2"
    phase="$3"
    subcmd="$4"
    shift 4

    [ -d "$hook_dir" ] || return 0

    for hook_file in "$hook_dir"/*.hook; do
        [ -f "$hook_file" ] || continue

        h_cmd=$(parse_hook_field "$hook_file" "Trigger" "Command")
        h_sub=$(parse_hook_field "$hook_file" "Trigger" "Subcommand")

        [ "$h_cmd" = "$cmd" ] || continue
        if [ -n "$h_sub" ] && [ "$h_sub" != "*" ] && [ "$h_sub" != "$subcmd" ]; then
            continue
        fi

        h_desc=$(parse_hook_field "$hook_file" "Action" "Description")
        h_when=$(parse_hook_field "$hook_file" "Action" "When")
        h_exec=$(parse_hook_field "$hook_file" "Action" "Exec")

        [ "$h_when" = "$phase" ] || continue
        [ -n "$h_exec" ] || continue

        if [ -n "$h_desc" ]; then
            run_hooks_log "$phase" "$h_desc"
        fi

        sh -c "$h_exec" _ "$@"
    done
}

run_matching_hooks() {
    cmd="$1" ; shift
    phase_num="$1" ; shift
    subcmd="${1:-*}"
    [ "$#" -gt 0 ] && shift

    if [ "$phase_num" -lt 0 ]; then
        phase="PreTransaction"
    else
        phase="PostTransaction"
    fi

    if [ -n "${PKG_HOOK_DIR:-}" ]; then
        run_hooks_in_dir "$PKG_HOOK_DIR" "$cmd" "$phase" "$subcmd" "$@"
    fi

    if [ -n "${USER_HOOK_DIR:-}" ]; then
        run_hooks_in_dir "$USER_HOOK_DIR" "$cmd" "$phase" "$subcmd" "$@"
    fi
}

[ "$#" -lt 2 ] && exit 0
run_matching_hooks "$@"
