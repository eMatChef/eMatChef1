#!/usr/bin/env bash
# Bricht ab, wenn die Adresse nicht privat (RFC 1918) ist: Messwerte dürfen nie öffentlich erreichbar sein.
set -euo pipefail
python3 - "${1:-}" <<'PY'
import ipaddress, sys
nets = [ipaddress.ip_network(n) for n in ("10.0.0.0/8", "172.16.0.0/12", "192.168.0.0/16")]
try:
    ok = any(ipaddress.ip_address(sys.argv[1]) in n for n in nets)
except ValueError:
    ok = False
if not ok:
    sys.exit("Fehler: Private Adresse fehlt oder ist öffentlich. Erlaubt sind nur 10.x, 172.16-31.x und 192.168.x.")
PY
