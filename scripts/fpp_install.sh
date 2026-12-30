#!/bin/bash
PLUGIN_DIR=$(cd "$(dirname "$0")/.." && pwd)
VENV="$PLUGIN_DIR/venv"
WRAPPER="/home/fpp/media/scripts/controller_network_readiness.sh"
echo "Installing Controller Network Readiness plugin..."
python3 -m venv "$VENV"
"$VENV/bin/pip" install --upgrade pip
"$VENV/bin/pip" install wyze-sdk python-kasa tplink-cloud-api
chmod +x "$PLUGIN_DIR/scripts/powercycle.py"
cat > "$WRAPPER" << 'WRAPPER'
#!/bin/bash
/home/fpp/media/plugins/fpp-controller-network-readiness/venv/bin/python3 \
  /home/fpp/media/plugins/fpp-controller-network-readiness/scripts/powercycle.py
WRAPPER
chmod +x "$WRAPPER"
echo "Installation complete."
