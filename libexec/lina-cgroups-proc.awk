#!/usr/bin/awk -f

function init_proc_patterns() {
    pat_nspid_prefix    = "^NSpid:[ \t]"
    pat_nspid_strip     = "^NSpid:[ \t]+"
    pat_state_prefix    = "^State:[ \t]"
    pat_vmrss_prefix    = "^VmRSS:[ \t]"
    pat_threads_prefix  = "^Threads:[ \t]"
    pat_ws_run          = "[ \t]+"
    pat_comm_whitespace = "[ \t\r\n]+"
}

function init_table_headers(    i) {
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

function extract_innermost_ns_pid(nspid_line, fallback_pid,    pid_list, pid_count) {
    sub(pat_nspid_strip, "", nspid_line)
    pid_count = split(nspid_line, pid_list, pat_ws_run)
    if (pid_count >= 1 && pid_list[pid_count] != "") {
        return pid_list[pid_count]
    }
    return fallback_pid
}

function get_ns_pid(kpid,    status_path, line, cpid) {
    status_path = "/proc/" kpid "/status"
    cpid = ""

    while ((getline line < status_path) > 0) {
        if (line ~ pat_nspid_prefix) {
            cpid = extract_innermost_ns_pid(line, kpid)
            break
        }
    }

    close(status_path)
    return cpid
}

function parse_status_line(line, st_map,    parts) {
    if (line ~ pat_state_prefix) {
        split(line, parts, pat_ws_run)
        if (parts[2] != "") {
            st_map["state"] = parts[2]
        }
    } else if (line ~ pat_vmrss_prefix) {
        split(line, parts, pat_ws_run)
        if (parts[2] != "") {
            st_map["rss"] = parts[2]
        }
    } else if (line ~ pat_threads_prefix) {
        split(line, parts, pat_ws_run)
        if (parts[2] != "") {
            st_map["threads"] = parts[2]
        }
    }
}

function populate_status_fields(kpid, st_map,    status_path, line) {
    st_map["state"] = "?"
    st_map["rss"] = "0"
    st_map["threads"] = "0"

    status_path = "/proc/" kpid "/status"
    while ((getline line < status_path) > 0) {
        parse_status_line(line, st_map)
    }

    close(status_path)
}

function sanitize_comm_name(raw_comm,    cleaned) {
    cleaned = raw_comm
    gsub(pat_comm_whitespace, "_", cleaned)
    if (cleaned == "") {
        return "?"
    }
    return cleaned
}

function get_comm(kpid,    comm_path, line) {
    comm_path = "/proc/" kpid "/comm"
    if ((getline line < comm_path) > 0) {
        close(comm_path)
        return sanitize_comm_name(line)
    }

    close(comm_path)
    return "?"
}

function track_width(row_idx, col_idx, val,    len) {
    rows[row_idx, col_idx] = val
    len = length(val)
    if (len > max_w[col_idx]) {
        max_w[col_idx] = len
    }
}

function print_row(c1, c2, c3, c4, c5, c6) {
    printf "%-*s %*s %-*s %*s %*s %-*s\n",
    max_w[1], c1,
    max_w[2], c2,
    max_w[3], c3,
    max_w[4], c4,
    max_w[5], c5,
    max_w[6], c6
}

BEGIN {
    init_proc_patterns()
    init_table_headers()
}

{
    kpid = $1 + 0
    if (kpid <= 0) {
        next
    }

    cpid = get_ns_pid(kpid)
    if (cpid == "") {
        next
    }

    delete proc_status
    populate_status_fields(kpid, proc_status)
    comm = get_comm(kpid)

    row_count++
    track_width(row_count, 1, cpid)
    track_width(row_count, 2, sprintf("%d", kpid))
    track_width(row_count, 3, proc_status["state"])
    track_width(row_count, 4, proc_status["rss"])
    track_width(row_count, 5, proc_status["threads"])
    track_width(row_count, 6, comm)
}

END {
    print_row(headers[1], headers[2], headers[3], headers[4], headers[5], headers[6])

    for (r = 1; r <= row_count; r++) {
        print_row(rows[r, 1], rows[r, 2], rows[r, 3], rows[r, 4], rows[r, 5], rows[r, 6])
    }
}
