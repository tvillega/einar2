function bytes_to_kib(bytes_val) {
    return int((bytes_val + 512) / 1024)
}

function init_io_table(    i) {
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

function track_width(row_idx, col_idx, val,    len) {
    rows[row_idx, col_idx] = val
    len = length(val)
    if (len > max_w[col_idx]) {
        max_w[col_idx] = len
    }
}

function print_io_row(c1, c2, c3, c4, c5) {
    printf "%-*s %*s %*s %*s %*s\n",
    max_w[1], c1,
    max_w[2], c2,
    max_w[3], c3,
    max_w[4], c4,
    max_w[5], c5
}

BEGIN {
    init_io_table()
}

NF >= 2 {
    dev = $1
    rbytes = 0
    wbytes = 0
    rios = 0
    wios = 0

    for (i = 2; i <= NF; i++) {
        split($i, kv, "=")
        if (kv[1] == "rbytes") {
            rbytes = kv[2] + 0
        } else if (kv[1] == "wbytes") {
            wbytes = kv[2] + 0
        } else if (kv[1] == "rios") {
            rios = kv[2] + 0
        } else if (kv[1] == "wios") {
            wios = kv[2] + 0
        }
    }

    row_count++
    track_width(row_count, 1, dev)
    track_width(row_count, 2, sprintf("%d", bytes_to_kib(rbytes)))
    track_width(row_count, 3, sprintf("%d", bytes_to_kib(wbytes)))
    track_width(row_count, 4, sprintf("%d", rios))
    track_width(row_count, 5, sprintf("%d", wios))
}

END {
    if (row_count == 0) {
        print "no io activity recorded"
        exit 0
    }

    print_io_row(headers[1], headers[2], headers[3], headers[4], headers[5])

    for (r = 1; r <= row_count; r++) {
        print_io_row(rows[r, 1], rows[r, 2], rows[r, 3], rows[r, 4], rows[r, 5])
    }
}
