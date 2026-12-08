#!/bin/sh

set -eu
IFS='
	'

if [ -z "${PKG_ROOT_DIR:-}" ]; then
    echo "err: ${0##*/} cannot be invoked directly" >&2
    exit 1
fi

CGROUP_ROOT="/sys/fs/cgroup"

normalize_labname() {
    printf '%s' "$1" | awk '{ gsub(/[^a-zA-Z0-9-]/, "_"); print tolower($0) }'
}

cgroups_resolve_target() {
    lab="${1:-}"
    cname="${2:-}"

    [ -n "$lab" ] && [ -n "$cname" ] || return 1

    norm_lab=$(normalize_labname "$lab")
    printf 'e2-%s-%s\n' "$norm_lab" "$cname"
}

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
    lab="${1:-}"
    cname="${2:-}"
    extra="${3:-}"

    if [ -z "$lab" ] || [ -z "$cname" ] || [ -n "$extra" ]; then
        echo "usage: cgroups route <lab-name> <container-name>" >&2
        return 1
    fi

    if ! c=$(cgroups_resolve_target "$lab" "$cname"); then
        echo "err: invalid lab or container target" >&2
        return 1
    fi

    if ! cid=$(cgroups_container_id "$c") || [ -z "$cid" ]; then
        echo "err: could not resolve docker ID for $c" >&2
        return 1
    fi

    if ! cg_path=$(cgroups_find_path "$cid"); then
        echo "err: cgroup path not found under $CGROUP_ROOT for container $c" >&2
        return 1
    fi

    printf '%s\n' "$cg_path"
}

cgroups_stat_proc() {
    cg_path="${1:-}"
    procs_file="$cg_path/cgroup.procs"

    if [ ! -f "$procs_file" ]; then
        echo "err: cgroup.procs not found in $cg_path" >&2
        return 1
    fi

    awk -f "$PKG_LIB_DIR/lina-cgroups-proc.awk" "$procs_file"
}

cgroups_stat_mem() {
    cg_path="${1:-}"
    cur_file="$cg_path/memory.current"
    max_file="$cg_path/memory.max"
    stat_file="$cg_path/memory.stat"

    if [ ! -f "$cur_file" ] || [ ! -f "$max_file" ] || [ ! -f "$stat_file" ]; then
        echo "err: memory files not found in $cg_path" >&2
        return 1
    fi

    if ! cur_bytes=$(cat "$cur_file"); then
        echo "err: failed to read $cur_file" >&2
        return 1
    fi

    if ! max_raw=$(cat "$max_file"); then
        echo "err: failed to read $max_file" >&2
        return 1
    fi

    awk -v cur="$cur_bytes" \
        -v max_raw="$max_raw" \
        -f "$PKG_LIB_DIR/lina-cgroups-mem.awk" "$stat_file"
}

cgroups_stat_cpu() {
    cg_path="${1:-}"
    stat_file="$cg_path/cpu.stat"
    max_file="$cg_path/cpu.max"
    weight_file="$cg_path/cpu.weight"

    if [ ! -f "$stat_file" ]; then
        echo "err: cpu.stat not found in $cg_path" >&2
        return 1
    fi

    max_raw="max 100000"
    if [ -f "$max_file" ]; then
        if ! max_raw=$(cat "$max_file"); then
            echo "err: failed to read $max_file" >&2
            return 1
        fi
    fi

    weight_raw="100"
    if [ -f "$weight_file" ]; then
        if ! weight_raw=$(cat "$weight_file"); then
            echo "err: failed to read $weight_file" >&2
            return 1
        fi
    fi

    awk -v max_raw="$max_raw" -v weight="$weight_raw" \
        -f "$PKG_LIB_DIR/lina-cgroups-cpu.awk" "$stat_file"
}

cgroups_stat_io() {
    cg_path="${1:-}"
    stat_file="$cg_path/io.stat"

    if [ ! -f "$stat_file" ]; then
        echo "err: io.stat not found in $cg_path" >&2
        return 1
    fi

    awk -f "$PKG_LIB_DIR/lina-cgroups-io.awk" "$stat_file"
}

cgroups_stat() {
    lab="${1:-}"
    cname="${2:-}"
    ctrl="${3:-}"
    extra="${4:-}"

    if [ -z "$lab" ] || [ -z "$cname" ] || [ -z "$ctrl" ] || [ -n "$extra" ]; then
        echo "usage: cgroups stat <lab-name> <container-name> cpu|io|proc|mem" >&2
        return 1
    fi

    case "$ctrl" in
        proc|mem|cpu|io)
            ;;
        *)
            echo "err: unsupported controller $ctrl" >&2
            return 1
            ;;
    esac

    cg_path=$(cgroups_route "$lab" "$cname")

    case "$ctrl" in
        proc) cgroups_stat_proc "$cg_path" ;;
        mem)  cgroups_stat_mem "$cg_path" ;;
        cpu)  cgroups_stat_cpu "$cg_path" ;;
        io)   cgroups_stat_io "$cg_path" ;;
    esac
}

[ -z "${1-}" ] && exit 0

while [ "${1-}" != "--" ] && [ -n "${1-}" ]; do
    case "$1" in
        stat|stats)
            shift
            cgroups_stat "$@"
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
