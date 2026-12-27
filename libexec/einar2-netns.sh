#!/bin/sh

set -eu
IFS='
	'

if [ -z "${PKG_ROOT_DIR:-}" ]; then
    echo "err: ${0##*/} cannot be invoked directly" >&2
    exit 1
fi

QUIET="${QUIET:-0}"

normalize_labname() {
    printf '%s' "$1" | awk '{ gsub(/[^a-zA-Z0-9-]/, "_"); print tolower($0) }'
}

netns_list_kernel() {
    [ "${QUIET:-0}" -ne 1 ] && echo "-> lsns -t net"
    lsns -t net
}

netns_list() {
    [ "${QUIET:-0}" -ne 1 ] && echo "-> ip netns list"
    ip netns list
}

netns_attach_one() {
    c="${1:-}"
    if [ -z "$c" ]; then
        echo "usage: netns attach container <container-name>" >&2
        return 1
    fi

    if [ -e "/run/netns/$c" ]; then
        [ "${QUIET:-0}" -ne 1 ] && echo "Skipping $c (already attached)"
        return 0
    fi

    P=$(docker inspect --format '{{ .State.Pid }}' "$c" 2>/dev/null)
    if [ -n "$P" ] && [ "$P" != "0" ]; then
        [ "${QUIET:-0}" -ne 1 ] && echo "$c -> $P"
        ip netns attach "$c" "$P"
    else
        echo "Warning: Could not get valid PID for $c" >&2
        return 1
    fi
}

netns_detach_one() {
    c="${1:-}"
    if [ -z "$c" ]; then
        echo "usage: netns detach container <container-name>" >&2
        return 1
    fi

    if [ -e "/run/netns/$c" ]; then
        [ "${QUIET:-0}" -ne 1 ] && echo "Detaching $c"
        ip netns delete "$c" 2>/dev/null || true
    else
        [ "${QUIET:-0}" -ne 1 ] && echo "Skipping $c (not attached)"
    fi
}

netns_attach_all() {
    netns_list

    [ "${QUIET:-0}" -ne 1 ] && echo ":: Attaching einar2 docker containers"

    rc=0
    for c in $(docker ps --format '{{.Names}}'); do
        case "$c" in
            e2-*)
                netns_attach_one "$c" || rc=1
                ;;
        esac
    done

    netns_list
    return "$rc"
}

netns_detach_all() {
    netns_list

    [ "${QUIET:-0}" -ne 1 ] && echo ":: Detaching einar2 docker containers"

    for ns_path in /run/netns/e2-*; do
        [ -e "$ns_path" ] || continue
        c="${ns_path##*/}"
        netns_detach_one "$c"
    done

    netns_list
    return 0
}

netns_detach_lab() {
    raw_lab="${1:-}"
    if [ -z "$raw_lab" ]; then
        echo "usage: netns detach lab <lab-name>" >&2
        return 1
    fi

    lab_normalized=$(normalize_labname "$raw_lab")
    prefix="e2-${lab_normalized}-"

    [ "${QUIET:-0}" -ne 1 ] && echo ":: Detaching existing namespaces for $lab_normalized"

    found=0
    for ns_path in /run/netns/"${prefix}"*; do
        [ -e "$ns_path" ] || continue
        found=1
        c="${ns_path##*/}"
        netns_detach_one "$c"
    done

    if [ "$found" -eq 0 ]; then
        [ "${QUIET:-0}" -ne 1 ] && echo "No existing namespaces found for $lab_normalized"
    fi

    return 0
}

netns_attach_lab() {
    raw_lab="${1:-}"
    if [ -z "$raw_lab" ]; then
        echo "usage: netns attach lab <lab-name>" >&2
        return 1
    fi

    lab_normalized=$(normalize_labname "$raw_lab")
    prefix="e2-${lab_normalized}-"

    netns_detach_lab "$lab_normalized"

    [ "${QUIET:-0}" -ne 1 ] && echo ":: Attaching running containers for $lab_normalized"
    rc=0
    found=0
    for c in $(docker ps --format '{{.Names}}'); do
        case "$c" in
            "${prefix}"*)
                found=1
                netns_attach_one "$c" || rc=1
                ;;
        esac
    done

    if [ "$found" -eq 0 ]; then
        echo "Warning: No running containers found for $lab_normalized" >&2
        return 1
    fi

    netns_list
    return "$rc"
}

netns_attach_cmd() {
    target="${1:-}"
    case "$target" in
        container)
            shift
            netns_attach_one "${1:-}"
            return $?
            ;;
        lab)
            shift
            netns_attach_lab "${1:-}"
            return $?
            ;;
        ""|all)
            netns_attach_all
            return $?
            ;;
        *)
            "$PKG_LIB_DIR/einar2-help.sh" netns
            return 1
            ;;
    esac
}

netns_detach_cmd() {
    target="${1:-}"
    case "$target" in
        container)
            shift
            netns_detach_one "${1:-}"
            return $?
            ;;
        lab)
            shift
            netns_detach_lab "${1:-}"
            return $?
            ;;
        ""|all)
            netns_detach_all
            return $?
            ;;
        *)
            "$PKG_LIB_DIR/einar2-help.sh" netns
            return 1
            ;;
    esac
}

netns_exec() {
    c="${1:-}"
    if [ -z "$c" ]; then
        echo "usage: netns exec <container-name> <command...>" >&2
        return 1
    fi
    shift
    [ "${QUIET:-0}" -ne 1 ] && echo "-> ip netns exec $c $*"
    ip netns exec "$c" "$@"
}

netns_peek() {
    c="${1:-}"
    if [ -z "$c" ]; then
        echo "usage: netns peek <container-name> [command...]" >&2
        return 1
    fi
    shift
    if [ "$#" -eq 0 ]; then
        set -- "${SHELL:-/bin/sh}"
    fi
    [ "${QUIET:-0}" -ne 1 ] && echo "-> nsenter --net=/run/netns/$c $*"
    nsenter --net=/run/netns/"$c" "$@"
}

while [ "${1-}" != "--" ] && [ -n "${1-}" ]; do
    case "$1" in
        --quiet)
            QUIET=1
            shift
            ;;
        attach)
            shift
            netns_attach_cmd "$@"
            exit $?
            ;;
        detach)
            shift
            netns_detach_cmd "$@"
            exit $?
            ;;
        list)
            shift
            netns_list_kernel "$@"
            exit $?
            ;;
        exec)
            shift
            netns_exec "$@"
            exit $?
            ;;
        peek)
            shift
            netns_peek "$@"
            exit $?
            ;;
        *)
            "$PKG_LIB_DIR/einar2-help.sh" netns
            exit 1
            ;;
    esac
    shift
done

if [ "${1-}" = '--' ]; then
    shift
fi

