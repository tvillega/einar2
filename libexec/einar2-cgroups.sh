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

cgroups_stat_proc() {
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

        function track_width(row_idx, col_idx, val,    len) {
            rows[row_idx, col_idx] = val
            len = length(val)
            if (len > max_w[col_idx]) max_w[col_idx] = len
        }

        BEGIN {
            headers[1] = "CPID"
            headers[2] = "KPID"
            headers[3] = "STATE"
            headers[4] = "RES"
            headers[5] = "THRDS"
            headers[6] = "COMM"

            for (i = 1; i <= 6; i++) {
                max_w[i] = length(headers[i])
            }
            row_count = 0
        }

        {
            kpid = $1 + 0
            if (kpid <= 0) next

            cpid = get_ns_pid(kpid)
            if (cpid == "") next

            delete st
            get_status_fields(kpid)
            comm = get_comm(kpid)

            row_count++
            track_width(row_count, 1, cpid)
            track_width(row_count, 2, sprintf("%d", kpid))
            track_width(row_count, 3, st["state"])
            track_width(row_count, 4, st["rss"])
            track_width(row_count, 5, st["threads"])
            track_width(row_count, 6, comm)
        }

        END {
            # Left-align CPID (1), STATE (3), COMM (6); right-align numeric columns (2, 4, 5)
            printf "%-*s %*s %-*s %*s %*s %-*s\n",
                max_w[1], headers[1],
                max_w[2], headers[2],
                max_w[3], headers[3],
                max_w[4], headers[4],
                max_w[5], headers[5],
                max_w[6], headers[6]

            for (r = 1; r <= row_count; r++) {
                printf "%-*s %*s %-*s %*s %*s %-*s\n",
                    max_w[1], rows[r, 1],
                    max_w[2], rows[r, 2],
                    max_w[3], rows[r, 3],
                    max_w[4], rows[r, 4],
                    max_w[5], rows[r, 5],
                    max_w[6], rows[r, 6]
            }
        }
    ' "$procs_file"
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

    cur_bytes=$(cat "$cur_file")
    max_raw=$(cat "$max_file")

    # Columns (in KiB, matching `free` default):
    #   $1 = total_kib   $2 = used_kib    $3 = free_kib
    #   $4 = shared_kib  $5 = buff_cache_kib  $6 = avail_kib
    awk -v cur="$cur_bytes" -v max_raw="$max_raw" '
        BEGIN {
            fmt = "%10s %10s %10s %10s %10s %10s\n"
            printf fmt, "TOTAL", "USED", "FREE", "SHARED", "BUFF", "AVAIL"
        }

        function bytes_to_kib(b) {
            return int((b + 512) / 1024)
        }

        $1 == "anon"   { anon = $2 + 0 }
        $1 == "file"   { file = $2 + 0 }
        $1 == "shmem"  { shmem = $2 + 0 }
        $1 == "kernel" { kernel = $2 + 0 }

        END {
            cur_kib = bytes_to_kib(cur + 0)
            buff_cache_kib = bytes_to_kib(file + 0)
            shared_kib = bytes_to_kib(shmem + 0)

            if (max_raw == "max") {
                total_kib = 0
                free_kib = 0
                avail_kib = 0
            } else {
                total_kib = bytes_to_kib(max_raw + 0)
                free_kib = total_kib - cur_kib
                if (free_kib < 0) free_kib = 0

                # Approximate reclaimable page cache + uncharged headroom
                avail_kib = free_kib + buff_cache_kib
                if (avail_kib > total_kib) avail_kib = total_kib
            }

            printf fmt, total_kib, cur_kib, free_kib, shared_kib, buff_cache_kib, avail_kib
        }
    ' "$stat_file"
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
    [ -f "$max_file" ] && max_raw=$(cat "$max_file")

    weight_raw="100"
    [ -f "$weight_file" ] && weight_raw=$(cat "$weight_file")

    # Columns:
    #   $1 = cores (quota/period, or "max")   $2 = weight
    #   $3 = total_s   $4 = user_s   $5 = sys_s
    #   $6 = throttled_s   $7 = throttle_pct
    awk -v max_raw="$max_raw" -v weight="$weight_raw" '
        $1 == "usage_usec"     { usage = $2 + 0 }
        $1 == "user_usec"      { user = $2 + 0 }
        $1 == "system_usec"    { sys = $2 + 0 }
        $1 == "nr_periods"     { periods = $2 + 0 }
        $1 == "nr_throttled"   { throttled = $2 + 0 }
        $1 == "throttled_usec" { throttled_us = $2 + 0 }

        END {
            split(max_raw, m, /[ \t]+/)
            if (m[1] == "max" || m[2] + 0 <= 0) {
                cores = "max"
            } else {
                cores = sprintf("%.2f", (m[1] + 0) / (m[2] + 0))
            }

            total_s = sprintf("%.2f", usage / 1000000)
            user_s  = sprintf("%.2f", user / 1000000)
            sys_s   = sprintf("%.2f", sys / 1000000)
            thr_s   = sprintf("%.2f", throttled_us / 1000000)
            thr_pct = (periods > 0) ? sprintf("%.1f%%", (throttled / periods) * 100) : "0.0%"

            fmt = "%-6s %6s %10s %10s %10s %10s %8s\n"
            printf fmt, "CORES", "WEIGHT", "TOTAL_S", "USER_S", "SYS_S", "THR_S", "THR_PCT"
            printf fmt, cores, weight, total_s, user_s, sys_s, thr_s, thr_pct
        }
    ' "$stat_file"
}

cgroups_stat_io() {
    cg_path="${1:-}"
    stat_file="$cg_path/io.stat"

    if [ ! -f "$stat_file" ]; then
        echo "err: io.stat not found in $cg_path" >&2
        return 1
    fi

    awk '
        function track_width(row_idx, col_idx, val,    len) {
            rows[row_idx, col_idx] = val
            len = length(val)
            if (len > max_w[col_idx]) max_w[col_idx] = len
        }

        BEGIN {
            headers[1] = "DEV"
            headers[2] = "R_KIB"
            headers[3] = "W_KIB"
            headers[4] = "RIOS"
            headers[5] = "WIOS"

            for (i = 1; i <= 5; i++) {
                max_w[i] = length(headers[i])
            }
            row_count = 0
        }

        NF >= 2 {
            dev = $1
            rbytes = 0
            wbytes = 0
            rios = 0
            wios = 0

            for (i = 2; i <= NF; i++) {
                split($i, kv, "=")
                if (kv[1] == "rbytes") rbytes = kv[2] + 0
                else if (kv[1] == "wbytes") wbytes = kv[2] + 0
                else if (kv[1] == "rios")   rios   = kv[2] + 0
                else if (kv[1] == "wios")   wios   = kv[2] + 0
            }

            row_count++
            track_width(row_count, 1, dev)
            track_width(row_count, 2, sprintf("%d", int((rbytes + 512) / 1024)))
            track_width(row_count, 3, sprintf("%d", int((wbytes + 512) / 1024)))
            track_width(row_count, 4, sprintf("%d", rios))
            track_width(row_count, 5, sprintf("%d", wios))
        }

        END {
            if (row_count == 0) {
                print "no io activity recorded"
                exit 0
            }

            fmt = "%-*s %*s %*s %*s %*s\n"
            printf fmt,
                max_w[1], headers[1],
                max_w[2], headers[2],
                max_w[3], headers[3],
                max_w[4], headers[4],
                max_w[5], headers[5]

            for (r = 1; r <= row_count; r++) {
                printf fmt,
                    max_w[1], rows[r, 1],
                    max_w[2], rows[r, 2],
                    max_w[3], rows[r, 3],
                    max_w[4], rows[r, 4],
                    max_w[5], rows[r, 5]
            }
        }
    ' "$stat_file"
}

cgroups_stat() {
    c="${1:-}"
    ctrl="${2:-}"
    extra="${3:-}"

    if [ -z "$c" ] || [ -z "$ctrl" ] || [ -n "$extra" ]; then
        echo "usage: cgroups stat <container-name> cpu|io|proc|mem" >&2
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

    cg_path=$(cgroups_route "$c")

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
