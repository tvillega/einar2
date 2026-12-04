#!/bin/sh

set -eu
IFS='
	'

if [ -z "${PKG_ROOT_DIR:-}" ]; then
    echo "err: ${0##*/} cannot be invoked directly" >&2
    exit 1
fi

CGROUP_ROOT="/sys/fs/cgroup"

cgroups_container_id() {
    c="${1:-}"
    [ -n "$c" ] || return 1
    docker inspect --format '{{ .Id }}' "$c" 2>/dev/null
}

cgroups_find_path() {
    cid="${1:-}"
    [ -n "$cid" ] || return 1

    for candidate in \
        "$CGROUP_ROOT/system.slice/docker-${cid}.scope" \
        "$CGROUP_ROOT/docker/${cid}" \
        "$CGROUP_ROOT/system.slice/cri-containerd-${cid}.scope" \
        "$CGROUP_ROOT/kubepods.slice/docker-${cid}.scope"
    do
        if [ -d "$candidate" ]; then
            printf '%s\n' "$candidate"
            return 0
        fi
    done

    return 1
}

cgroups_route() {
    c="${1:-}"
    if [ -z "$c" ]; then
        echo "usage: cgroups route <container-name>" >&2
        return 1
    fi

    cid=$(cgroups_container_id "$c")
    if [ -z "$cid" ]; then
        echo "err: could not resolve docker ID for $c" >&2
        return 1
    fi

    cg_path=$(cgroups_find_path "$cid" || true)
    if [ -z "$cg_path" ]; then
        echo "err: cgroup path not found under $CGROUP_ROOT for container $c" >&2
        return 1
    fi

    printf '%s\n' "$cg_path"
}

cgroups_probe_proc() {
    cg_path="${1:-}"
    procs_file="$cg_path/cgroup.procs"

    if [ ! -f "$procs_file" ]; then
        echo "err: cgroup.procs not found in $cg_path" >&2
        return 1
    fi

    # Columns:
    #   $1 = container_pid   $2 = kernel_pid      $3 = state
    #   $4 = rss_kb          $5 = threads         $6 = comm
    awk '
        function get_ns_pid(kpid,    f, line, n, arr) {
            f = "/proc/" kpid "/status"
            while ((getline line < f) > 0) {
                if (line ~ /^NSpid:[ \t]/) {
                    close(f)
                    sub(/^NSpid:[ \t]+/, "", line)
                    n = split(line, arr, /[ \t]+/)
                    return (n >= 1 ? arr[n] : kpid)
                }
            }
            close(f)
            return ""
        }

        function get_status_fields(kpid,    f, line, out) {
            out["state"] = "?"
            out["rss"] = "0"
            out["threads"] = "0"
            f = "/proc/" kpid "/status"
            while ((getline line < f) > 0) {
                if (line ~ /^State:[ \t]/) {
                    split(line, a, /[ \t]+/)
                    out["state"] = a[2]
                } else if (line ~ /^VmRSS:[ \t]/) {
                    split(line, a, /[ \t]+/)
                    out["rss"] = a[2]
                } else if (line ~ /^Threads:[ \t]/) {
                    split(line, a, /[ \t]+/)
                    out["threads"] = a[2]
                }
            }
            close(f)
        }

        function get_comm(kpid,    f, line) {
            f = "/proc/" kpid "/comm"
            if ((getline line < f) > 0) {
                close(f)
                gsub(/[ \t\r\n]+/, "_", line)
                return (line != "" ? line : "?")
            }
            close(f)
            return "?"
        }

        {
            kpid = $1 + 0
            if (kpid <= 0) next

            cpid = get_ns_pid(kpid)
            if (cpid == "") next

            delete st
            get_status_fields(kpid)
            comm = get_comm(kpid)

            printf "%s %d %s %s %s %s\n", cpid, kpid, st["state"], st["rss"], st["threads"], comm
        }
    ' "$procs_file"
}

cgroups_probe() {
    c="${1:-}"
    ctrl="${2:-}"
    extra="${3:-}"

    if [ -z "$c" ] || [ -z "$ctrl" ] || [ -n "$extra" ]; then
        echo "usage: cgroups probe <container-name> cpu|io|memory|cgroup|proc" >&2
        return 1
    fi

    case "$ctrl" in
        cpu|io|memory|cgroup|proc)
            ;;
        *)
            echo "err: unsupported controller $ctrl" >&2
            return 1
            ;;
    esac

    cg_path=$(cgroups_route "$c")

    if [ "$ctrl" = "proc" ]; then
        cgroups_probe_proc "$cg_path"
        return $?
    fi

    stat_file="$cg_path/${ctrl}.stat"
    if [ ! -f "$stat_file" ]; then
        echo "err: stat file not found for controller $ctrl in $cg_path" >&2
        return 1
    fi

    cat "$stat_file"
}

[ -z "${1-}" ] && exit 0

while [ "${1-}" != "--" ] && [ -n "${1-}" ]; do
    case "$1" in
        probe)
            shift
            cgroups_probe "$@"
            exit $?
            ;;
        route)
            shift
            cgroups_route "$@"
            exit $?
            ;;

        *)
            "$PKG_LIB_DIR/einar2-help.sh" cgroups
            exit 1
            ;;
    esac
    shift
done

if [ "${1-}" = '--' ]; then
    shift
fi
