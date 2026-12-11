#!/usr/bin/env bash
# Zapisuje co 5 s stan Raspberry Pi do pliku CSV (uruchamiaj na Pi, w trakcie testu).
#   ./loadtest/pi-monitor.sh wyniki/ramp-v1.csv
# Zatrzymanie: Ctrl+C.
#
# Kolumny: czas, CPU całego Pi (%), load average (1 min), zajęty RAM (MB), temperatura (°C),
# throttling (0x0 = OK), a potem CPU i RAM kontenerów aplikacji i bazy.

out="${1:-monitor.csv}"
mkdir -p "$(dirname "$out")"
echo "czas,cpu_proc,load1,ram_mb,temp_c,throttled,app_cpu,app_ram,db_cpu,db_ram" > "$out"
echo "Zapisuję do $out (Ctrl+C kończy)"

while true; do
    czas=$(date +%H:%M:%S)
    cpu=$(vmstat 1 2 | tail -1 | awk '{print 100 - $15}')
    load1=$(cut -d' ' -f1 /proc/loadavg)
    ram=$(free -m | awk '/^Mem:/ {print $3}')
    temp=$(vcgencmd measure_temp | grep -o '[0-9.]\+' | head -1)
    thr=$(vcgencmd get_throttled | cut -d= -f2)

    stats=$(docker stats --no-stream --format '{{.Name}} {{.CPUPerc}} {{.MemUsage}}')
    app=$(echo "$stats" | awk '/-app-/ {gsub("%","",$2); print $2 "," $3}')
    db=$(echo "$stats" | awk '/-db-/ {gsub("%","",$2); print $2 "," $3}')

    echo "$czas,$cpu,$load1,$ram,$temp,$thr,${app:-,},${db:-,}" | tee -a "$out"
    sleep 3
done
