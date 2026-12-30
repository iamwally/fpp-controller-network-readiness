#!/bin/bash
rm -rf "$(cd "$(dirname "$0")/.." && pwd)/venv"
rm -f /home/fpp/media/scripts/controller_network_readiness.sh
echo "Uninstalled."
