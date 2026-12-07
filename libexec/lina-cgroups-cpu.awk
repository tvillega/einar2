function format_cores(raw_max,    parts, quota, period) {
    split(raw_max, parts, /[ \t]+/)
    quota = parts[1] + 0
    period = parts[2] + 0

    if (parts[1] == "max" || period <= 0) {
        return "max"
    }

    return sprintf("%.2f", quota / period)
}

function usec_to_sec_str(usec_val) {
    return sprintf("%.2f", usec_val / 1000000)
}

function format_throttle_pct(throttled_cnt, period_cnt) {
    if (period_cnt <= 0) {
        return "0.0%"
    }

    return sprintf("%.1f%%", (throttled_cnt / period_cnt) * 100)
}

$1 == "usage_usec"     { usage = $2 + 0 }
$1 == "user_usec"      { user = $2 + 0 }
$1 == "system_usec"    { sys = $2 + 0 }
$1 == "nr_periods"     { periods = $2 + 0 }
$1 == "nr_throttled"   { throttled = $2 + 0 }
$1 == "throttled_usec" { throttled_us = $2 + 0 }

END {
    cores = format_cores(max_raw)
    total_s = usec_to_sec_str(usage)
    user_s = usec_to_sec_str(user)
    sys_s = usec_to_sec_str(sys)
    thr_s = usec_to_sec_str(throttled_us)
    thr_pct = format_throttle_pct(throttled, periods)

    row_fmt = "%-6s %6s %10s %10s %10s %10s %8s\n"
    printf row_fmt, "CORES", "WEIGHT", "TOTAL_S", "USER_S", "SYS_S", "THR_S", "THR_PCT"
    printf row_fmt, cores, weight, total_s, user_s, sys_s, thr_s, thr_pct
}
