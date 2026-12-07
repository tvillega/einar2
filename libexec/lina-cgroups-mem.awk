function bytes_to_kib(bytes_val) {
    return int((bytes_val + 512) / 1024)
}

function clamp_non_negative(num) {
    return (num < 0 ? 0 : num)
}

BEGIN {
    row_fmt = "%10s %10s %10s %10s %10s %10s\n"
    printf row_fmt, "TOTAL", "USED", "FREE", "SHARED", "BUFF", "AVAIL"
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
        free_kib = clamp_non_negative(total_kib - cur_kib)
        avail_kib = free_kib + buff_cache_kib
        if (avail_kib > total_kib) {
            avail_kib = total_kib
        }
    }

    printf row_fmt, total_kib, cur_kib, free_kib, shared_kib, buff_cache_kib, avail_kib
}
