#!/bin/bash
# Titik masuk di server. authorized_keys memaksa kunci GitHub menjalankan skrip ini saja.
# Argumen dari SSH (SSH_ORIGINAL_COMMAND) harus berupa SHA commit 40 karakter.
set -euo pipefail

sha="${SSH_ORIGINAL_COMMAND:-}"
[[ "$sha" =~ ^[0-9a-f]{40}$ ]] || { echo "SHA tidak valid, deploy dibatalkan"; exit 1; }

rm -rf /root/sf-deploy
git clone -q https://github.com/fachry2204/dimensisuara-sf /root/sf-deploy
cd /root/sf-deploy
git checkout -q "$sha"
bash deploy/deploy.sh
rm -rf /root/sf-deploy
