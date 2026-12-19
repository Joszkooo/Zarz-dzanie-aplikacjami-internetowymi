#!/usr/bin/env bash
# Pokazuje nagłówki strony menu i jej plików CSS/JS: kompresję, cache nginx (X-Cache), Cache-Control.
#   bash loadtest/sprawdz-assets.sh http://192.168.1.16:8000
base="${1:-http://localhost:8000}"
show() { grep -iE '^(HTTP/|x-cache|content-encoding|cache-control|content-type)' | tr -d '\r'; }

echo "== /food-hall/menus"
curl -s -o /dev/null -D - -H 'Accept-Encoding: gzip' "$base/food-hall/menus" | show

curl -s "$base/food-hall/menus" \
  | grep -oE '(src|href)="[^"]*/(_assets|livewire)/[^"]+"' \
  | sed -E 's/^(src|href)="//; s/"$//; s/&amp;/\&/g; s#^https?://[^/]+##' \
  | sort -u \
  | while read -r path; do
      echo "== $path"
      curl -s -o /dev/null -D - -H 'Accept-Encoding: gzip' "$base$path" | show
    done
