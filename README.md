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
```
Here is a sample of what the logs will show:

2026-12-26 09:29:14,960 INFO Mapped 192.168.10.3 -> plug 'FPP03'
2026-12-26 09:29:14,960 INFO Mapped 192.168.10.4 -> plug 'MegaTree 1'
2026-12-26 09:29:14,960 INFO Mapped 192.168.10.5 -> plug 'F8-B'
2026-12-26 09:29:14,960 INFO Mapped 192.168.10.6 -> plug 'FPP06'
2026-12-26 09:29:14,960 INFO Mapped 192.168.10.7 -> plug 'Circle 1'
2026-12-26 09:29:14,960 INFO Mapped 192.168.10.8 -> plug 'Trees Side 1'
2026-12-26 09:29:14,960 INFO Mapped 192.168.10.9 -> plug 'Corner 1'
2026-12-26 09:29:14,961 INFO Mapped 192.168.10.10 -> plug 'House Front Right 1'
2026-12-26 09:29:14,961 INFO --- Attempt 1/8 ---
2026-12-26 09:29:15,979 INFO 192.168.10.10 is UP
2026-12-26 09:29:16,998 INFO 192.168.10.9 is UP
2026-12-26 09:29:18,015 INFO 192.168.10.3 is UP
2026-12-26 09:29:19,033 INFO 192.168.10.8 is UP
2026-12-26 09:29:20,050 INFO 192.168.10.5 is UP
2026-12-26 09:29:21,118 INFO 192.168.10.6 is UP
2026-12-26 09:29:22,136 INFO 192.168.10.4 is UP
2026-12-26 09:29:25,160 WARNING 192.168.10.7 is DOWN
2026-12-26 09:29:25,160 INFO Power cycling Circle 1
2026-12-26 09:29:25,162 INFO requesting POST to https://api.wyzecam.com/app/v2/device/set_property
2026-12-26 09:29:27,545 INFO requesting POST to https://api.wyzecam.com/app/v2/home_page/get_object_list
2026-12-26 09:29:28,318 INFO requesting POST to https://api.wyzecam.com/app/v2/device/get_property_list
2026-12-26 09:29:28,684 INFO requesting POST to https://api.wyzecam.com/app/v2/device/timer/get
2026-12-26 09:29:29,040 INFO   After OFF: is_on=False
2026-12-26 09:29:44,042 INFO requesting POST to https://api.wyzecam.com/app/v2/device/set_property
2026-12-26 09:29:46,436 INFO requesting POST to https://api.wyzecam.com/app/v2/home_page/get_object_list
2026-12-26 09:29:47,138 INFO requesting POST to https://api.wyzecam.com/app/v2/device/get_property_list
2026-12-26 09:29:47,513 INFO requesting POST to https://api.wyzecam.com/app/v2/device/timer/get
2026-12-26 09:29:47,868 INFO   After ON:  is_on=False
2026-12-26 09:29:47,869 INFO Waiting 120s for controllers to boot...
2026-12-26 09:31:47,869 INFO --- Attempt 2/8 ---
2026-12-26 09:31:48,888 INFO 192.168.10.7 is UP
2026-12-26 09:31:48,889 INFO ===== Final status =====
2026-12-26 09:31:49,956 INFO   192.168.10.3: UP
2026-12-26 09:31:50,973 INFO   192.168.10.4: UP
2026-12-26 09:31:51,991 INFO   192.168.10.5: UP
2026-12-26 09:31:53,058 INFO   192.168.10.6: UP
2026-12-26 09:31:54,076 INFO   192.168.10.7: UP
2026-12-26 09:31:55,094 INFO   192.168.10.8: UP
2026-12-26 09:31:56,111 INFO   192.168.10.9: UP
2026-12-26 09:31:57,128 INFO   192.168.10.10: UP
2026-12-26 09:31:57,129 INFO All controllers online. Ready for show.
```

## Requirements

- FPP 8.0 or newer
- For Wyze: API Key and Key ID from https://developer-api-console.wyze.com/
