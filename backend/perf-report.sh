#!/bin/sh
# TEMPORARY - summarizes /tmp/perf.log from the perf/request-timing branch, never merge.
# usage: sh perf-report.sh perf.log
awk '
{
  p = $4; gsub(/[0-9]+/, "#", p); gsub(/\/unit\/[^\/]+/, "/unit/X", p)
  k = $3 " " p
  n[k]++; total++
  for (i = 6; i <= NF; i++) {
    split($i, kv, "="); split(kv[2], v, "/")
    if (kv[1] == "wall") { wall[k] += v[1]; allWall += v[1] }
    else if (kv[1] == "cpu") { cpu[k] += v[1]; allCpu += v[1] }
    else if (kv[1] == "mem") { mem[k] += v[1] }
    else if (kv[1] == "db") { dbn[k] += v[1]; dbms[k] += v[2] }
    else if (kv[1] == "bc") { bcn[k] += v[1]; bcms[k] += v[2] }
    else { pw[k, kv[1]] += v[1]; pc[k, kv[1]] += v[2]; phases[kv[1]] = 1 }
  }
}
END {
  printf "%d requests, avg wall %.2f ms, avg cpu %.2f ms, cpu total %.1f s\n\n", total, allWall / total, allCpu / total, allCpu / 1000
  printf "%7s %7s %7s %6s %9s %9s  %s\n", "count", "wall", "cpu", "memKiB", "db n/ms", "bc n/ms", "endpoint"
  for (k in n) {
    printf "%7d %7.2f %7.2f %6d %3.1f/%5.2f %3.1f/%5.2f  %s\n", n[k], wall[k] / n[k], cpu[k] / n[k], mem[k] / n[k], dbn[k] / n[k], dbms[k] / n[k], bcn[k] / n[k], bcms[k] / n[k], k
    line = "        phases wall/cpu ms:"
    split("autoload config dbconnect setup routing token owner run rest", order, " ")
    for (i = 1; i <= 9; i++) if ((k, order[i]) in pw) line = line sprintf(" %s=%.2f/%.2f", order[i], pw[k, order[i]] / n[k], pc[k, order[i]] / n[k])
    print line
  }
}' "$1"
