#!/usr/bin/env bash
# Wyłącza oszczędzanie energii Wi-Fi na Raspberry Pi (power save gubi połączenia pod obciążeniem).
#   bash loadtest/pi-wifi.sh
# Działa od razu i zostaje po restarcie (NetworkManager w Raspberry Pi OS Bookworm).
set -e

echo "Przed: $(iw wlan0 get power_save)"

# Od razu, bez rozłączania SSH
sudo iw wlan0 set power_save off

# Na stałe: ustawienie połączenia Wi-Fi w NetworkManagerze (2 = wyłączone)
con=$(nmcli -t -f NAME,DEVICE connection show --active | awk -F: '$2 == "wlan0" {print $1}')
if [ -n "$con" ]; then
    sudo nmcli connection modify "$con" 802-11-wireless.powersave 2
    echo "Połączenie \"$con\": powersave=2 (zostanie po restarcie)"
else
    echo "UWAGA: brak aktywnego połączenia Wi-Fi na wlan0 w NetworkManagerze. Ustawienie działa tylko do restartu Pi."
fi

echo "Po: $(iw wlan0 get power_save)"
