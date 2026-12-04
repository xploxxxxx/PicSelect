#!/usr/bin/env bash
# PicSelect – Firewall der VM (nftables, eigene Tabelle, andere Regeln bleiben unberührt)
#   Galerie-Port nur vom nginx-Proxy, Syncthing (22000) von überall, SSH aus FW_ADMIN_NET (leer = überall)
set -euo pipefail
ENV=/opt/picselect/.env
envget() { grep -E "^$1=" "$ENV" | tail -1 | cut -d= -f2- | tr -d '[:space:]'; }
PROXIES=$(envget KF_TRUSTED_PROXIES)
PORT=$(envget WEB_PORT); PORT=${PORT:-8080}
ADMIN=$(envget FW_ADMIN_NET)

v4=(); v6=()
for ip in ${PROXIES//,/ }; do
  [[ "$ip" == *:* ]] && v6+=("$ip") || v4+=("$ip")
done
join() { local IFS=,; echo "$*"; }

rules="tcp dport 22 accept"
if [[ -n "$ADMIN" ]]; then
  [[ "$ADMIN" == *:* ]] && rules="ip6 saddr { $ADMIN } tcp dport 22 accept" || rules="ip saddr { $ADMIN } tcp dport 22 accept"
fi
web=""
[[ ${#v4[@]} -gt 0 ]] && web+="    ip saddr { $(join "${v4[@]}") } tcp dport $PORT accept"$'\n'
[[ ${#v6[@]} -gt 0 ]] && web+="    ip6 saddr { $(join "${v6[@]}") } tcp dport $PORT accept"$'\n'

nft -f - <<NFT
table inet picselect
delete table inet picselect
table inet picselect {
  chain input {
    type filter hook input priority 0; policy drop;
    ct state established,related accept
    ct state invalid drop
    iif "lo" accept
    meta l4proto { icmp, ipv6-icmp } accept
    udp dport 68 accept
    $rules
$web    tcp dport 22000 accept
    udp dport 22000 accept
    udp dport 21027 accept
  }
}
NFT
echo "Firewall aktiv: Galerie-Port $PORT nur von ${PROXIES:-niemandem}, SSH ${ADMIN:-von überall}, Syncthing 22000"
