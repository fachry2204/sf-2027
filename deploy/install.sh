#!/bin/bash
# Dijalankan SEKALI di server: curl -fsSL <url-skrip-ini> | bash -s <IP-server>
# Memasang titik masuk deploy, membuat kunci khusus GitHub, lalu mencetak dua nilai untuk secrets GitHub.
set -euo pipefail

IP="${1:?IP server wajib diisi}"
REF="${REF:-main}"
KEY=/root/.ssh/github_deploy

curl -fsSL "https://raw.githubusercontent.com/fachry2204/dimensisuara-sf/$REF/deploy/entry.sh" -o /root/sf-deploy-entry.sh
chmod 700 /root/sf-deploy-entry.sh

rm -f "$KEY" "$KEY.pub"
ssh-keygen -q -t ed25519 -N '' -C github-deploy -f "$KEY"
touch /root/.ssh/authorized_keys
sed -i '/ github-deploy$/d' /root/.ssh/authorized_keys
echo "restrict,command=\"/root/sf-deploy-entry.sh\" $(cat "$KEY.pub")" >> /root/.ssh/authorized_keys

echo
echo "===== DEPLOY_SSH_KEY: salin semua, dari BEGIN sampai END ====="
cat "$KEY"
echo "===== DEPLOY_KNOWN_HOSTS: salin satu baris ini ====="
echo "$IP $(cut -d' ' -f1,2 /etc/ssh/ssh_host_ed25519_key.pub)"
echo "===== selesai ====="
# Kunci privat hanya boleh ada di GitHub.
rm -f "$KEY" "$KEY.pub"
