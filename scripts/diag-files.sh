#!/bin/sh
# Read-only: list each app file's short sha256 for one site (argument: domain).
cd /home/u505258865/domains/$1/public_html && find app config routes public/assets resources/views database/migrations -type f \( -name '*.php' -o -name '*.js' -o -name '*.css' \) | sort | xargs sha256sum | cut -c1-12,65-
