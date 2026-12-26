# Controller Network Readiness

Wizard-driven plugin that verifies all your FPP controllers are online before showtime and automatically power-cycles offline ones using smart plugs.

## Installation

1. In FPP go to **Content Setup → Plugins**
2. Paste this URL and click **Retrieve Plugin Info**:
   ```
   https://raw.githubusercontent.com/iamwally/fpp-controller-network-readiness/main/pluginInfo.json
   ```
3. Click **Install**
4. After install, find it under **Status/Control → Plugins → Controller Network Readiness** and walk through the setup wizard.

## What the wizard does

1. Asks if you use one brand of smart plug or multiple
2. Lets you select brands (Wyze fully supported; Kasa and Home Assistant stubs ready)
3. Collects credentials for each brand
4. Discovers your FPP controllers via multi-sync and your smart plugs via their APIs
5. Lets you map controllers (discovered or manually entered IPs) to plug names from full dropdowns
6. Saves the configuration

Every step has a **Back** button and a **Start Over** link.

## Usage

The install script creates a wrapper at:
```
/home/fpp/media/scripts/controller_network_readiness.sh
```

Add a Script item to your startup playlist and select `controller_network_readiness.sh`.

Logs are written to `/home/fpp/media/logs/controller_network_readiness.log`.

## Requirements

- FPP 8.0 or newer
- For Wyze: API Key and Key ID from https://developer-api-console.wyze.com/
