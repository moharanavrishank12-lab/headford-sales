#!/usr/bin/env bash
# Ek key badlo bina sab dobara bhare:  bash scripts/set-key.sh CLAUDE_API_KEY
set -e; cd "$(dirname "$0")/.."
[ -n "$1" ] || { echo "Naam do, jaise: bash scripts/set-key.sh CLAUDE_API_KEY"; exit 1; }
read -rsp "$1 ki nayi value: " V; echo
php -r '$f=".env";$k=$argv[1];$v=$argv[2];$s=file_get_contents($f);$l=$k."=".(preg_match("/[\\s#\"]/",$v)?"\"".addcslashes($v,"\"\\\\")."\"":$v);$s=preg_match("/^".$k."=.*$/m",$s)?preg_replace("/^".$k."=.*$/m",addcslashes($l,"\\\\$"),$s):$s."\n".$l;file_put_contents($f,$s);' "$1" "$V"
php artisan config:cache >/dev/null && echo "$1 save ho gaya."
