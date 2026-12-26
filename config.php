<?php
$pluginName = "fpp-controller-network-readiness";
$configFile = "/home/fpp/media/config/plugin.fpp-controller-network-readiness";
$resetUrl = "plugin.php?plugin=fpp-controller-network-readiness&page=config.php&reset=1";

function load_config($file) {
    if (!file_exists($file)) return [];
    $data = json_decode(file_get_contents($file), true);
    return is_array($data) ? $data : [];
}

function save_config($file, $data) {
    file_put_contents($file, json_encode($data, JSON_PRETTY_PRINT));
}

$config = load_config($configFile);

// Reset wizard if requested
if (isset($_GET['reset'])) {
    $config = ['wizard_step' => 1];
    save_config($configFile, $config);
}

// Handle form posts — always merge into the latest on-disk config
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['step'])) {
    $config = load_config($configFile);  // re-read so we never lose prior keys
    $postedStep = (int)$_POST['step'];
    $action = $_POST['action'] ?? 'next';

    if ($action === 'back') {
        $config['wizard_step'] = max(1, $postedStep - 1);
    } else {
        switch ($postedStep) {
            case 1:
                $config['multi_brand'] = ($_POST['multi_brand'] ?? 'no') === 'yes';
                $config['wizard_step'] = 2;
                break;
            case 2:
                $config['brands'] = $_POST['brands'] ?? [];
                $config['wizard_step'] = 3;
                break;
            case 3:
                $config['credentials'] = $_POST['credentials'] ?? [];
                $config['wizard_step'] = 4;
                break;
            case 4:
                $config['wizard_step'] = 5;
                break;
            case 5:
                $controllers = $_POST['controllers'] ?? [];
                $manuals = $_POST['controllers_manual'] ?? [];
                $plugs = $_POST['plugs'] ?? [];
                $lines = [];
                foreach ($controllers as $idx => $ctrl) {
                    $manual = trim($manuals[$idx] ?? '');
                    $ctrl = trim($manual ?: $ctrl);
                    $plug = trim($plugs[$idx] ?? '');
                    if ($ctrl && $plug) {
                        $lines[] = "$ctrl=$plug";
                    }
                }
                $config['mappings'] = implode("\n", $lines);
                $config['off_secs'] = (int)($_POST['off_secs'] ?? 15);
                $config['boot_wait'] = (int)($_POST['boot_wait'] ?? 120);
                $config['max_attempts'] = (int)($_POST['max_attempts'] ?? 8);
                $config['wizard_step'] = 6;
                break;
            case 6:
                $config['wizard_complete'] = true;
                $config['wizard_step'] = 6;
                break;
        }
    }
    save_config($configFile, $config);
}

$currentStep = $config['wizard_step'] ?? 1;

// Helper: get FPP multi-sync systems
function get_fpp_controllers() {
    $url = "http://127.0.0.1/api/fppd/multiSyncSystems";
    $ctx = stream_context_create(['http' => ['timeout' => 3]]);
    $json = @file_get_contents($url, false, $ctx);
    if (!$json) return [];
    $data = json_decode($json, true);
    $list = [];
    if (isset($data['systems']) && is_array($data['systems'])) {
        foreach ($data['systems'] as $sys) {
            $ip = $sys['address'] ?? '';
            $host = $sys['hostname'] ?? $ip;
            $type = $sys['type'] ?? '';
            if ($ip && $host) {
                $list[] = [
                    'ip' => $ip,
                    'hostname' => $host,
                    'label' => "$host ($ip)" . ($type ? " [$type]" : "")
                ];
            }
        }
    }
    return $list;
}
?>

<div class="container">
  <h2>Controller Network Readiness</h2>
  <p>Step <?php echo $currentStep; ?> of 6</p>
  <hr>

  <?php if ($currentStep == 1): ?>
    <h4>Do you use more than one brand of smart plug?</h4>
    <form method="post">
      <input type="hidden" name="step" value="1">
      <div class="form-check">
        <input class="form-check-input" type="radio" name="multi_brand" value="no" id="single" <?= ($config['multi_brand'] ?? false) ? '' : 'checked' ?>>
        <label class="form-check-label" for="single">No, just one brand</label>
      </div>
      <div class="form-check">
        <input class="form-check-input" type="radio" name="multi_brand" value="yes" id="multi" <?= ($config['multi_brand'] ?? false) ? 'checked' : '' ?>>
        <label class="form-check-label" for="multi">Yes, multiple brands</label>
      </div>
      <br>
      <button type="submit" class="btn btn-primary">Next</button>
      <a href="<?= $resetUrl ?>" class="btn btn-secondary">Start Over</a>
    </form>

  <?php elseif ($currentStep == 2): ?>
    <h4>Select your smart plug brand(s)</h4>
    <form method="post">
      <input type="hidden" name="step" value="2">
      <?php $selected = $config['brands'] ?? ['wyze']; ?>
      <div class="form-check">
        <input class="form-check-input" type="checkbox" name="brands[]" value="wyze" id="wyze" <?= in_array('wyze', $selected) ? 'checked' : '' ?>>
        <label class="form-check-label" for="wyze">Wyze</label>
      </div>
      <div class="form-check">
        <input class="form-check-input" type="checkbox" name="brands[]" value="kasa" id="kasa" <?= in_array('kasa', $selected) ? 'checked' : '' ?>>
        <label class="form-check-label" for="kasa">TP-Link / Kasa</label>
      </div>
      <div class="form-check">
        <input class="form-check-input" type="checkbox" name="brands[]" value="ha" id="ha" <?= in_array('ha', $selected) ? 'checked' : '' ?>>
        <label class="form-check-label" for="ha">Home Assistant</label>
      </div>
      <br>
      <button type="submit" name="action" value="back" class="btn btn-secondary">Back</button>
      <button type="submit" class="btn btn-primary">Next</button>
      <a href="<?= $resetUrl ?>" class="btn btn-outline-secondary">Start Over</a>
    </form>

  <?php elseif ($currentStep == 3): ?>
    <h4>Enter credentials for your plug(s)</h4>
    <form method="post">
      <input type="hidden" name="step" value="3">
      <?php
      $brands = $config['brands'] ?? ['wyze'];
      foreach ($brands as $brand):
        echo "<h5>" . ucfirst($brand) . "</h5>";
        if ($brand === 'wyze'): ?>
          <div class="form-group">
            <label>Email</label>
            <input type="text" name="credentials[wyze][email]" class="form-control" value="<?= htmlspecialchars($config['credentials']['wyze']['email'] ?? '') ?>">
          </div>
          <div class="form-group">
            <label>Password</label>
            <input type="password" name="credentials[wyze][password]" class="form-control" value="<?= htmlspecialchars($config['credentials']['wyze']['password'] ?? '') ?>">
          </div>
          <div class="form-group">
            <label>API Key (60 characters)</label>
            <input type="text" name="credentials[wyze][api_key]" class="form-control" value="<?= htmlspecialchars($config['credentials']['wyze']['api_key'] ?? '') ?>">
          </div>
          <div class="form-group">
            <label>Key ID (36 characters)</label>
            <input type="text" name="credentials[wyze][key_id]" class="form-control" value="<?= htmlspecialchars($config['credentials']['wyze']['key_id'] ?? '') ?>">
          </div>
        <?php elseif ($brand === 'kasa'): ?>
          <p>Kasa support coming soon — local discovery will be used.</p>
        <?php elseif ($brand === 'ha'): ?>
          <div class="form-group">
            <label>Home Assistant URL</label>
            <input type="text" name="credentials[ha][url]" class="form-control" value="<?= htmlspecialchars($config['credentials']['ha']['url'] ?? '') ?>">
          </div>
          <div class="form-group">
            <label>Long-Lived Access Token</label>
            <input type="text" name="credentials[ha][token]" class="form-control" value="<?= htmlspecialchars($config['credentials']['ha']['token'] ?? '') ?>">
          </div>
        <?php endif;
      endforeach; ?>
      <br>
      <button type="submit" name="action" value="back" class="btn btn-secondary">Back</button>
      <button type="submit" class="btn btn-primary">Next</button>
      <a href="<?= $resetUrl ?>" class="btn btn-outline-secondary">Start Over</a>
    </form>

  <?php elseif ($currentStep == 4): ?>
    <h4>Ready to map controllers</h4>
    <p>The next step will discover your FPP controllers and smart plugs.</p>
    <form method="post">
      <input type="hidden" name="step" value="4">
      <button type="submit" name="action" value="back" class="btn btn-secondary">Back</button>
      <button type="submit" class="btn btn-primary">Next</button>
      <a href="<?= $resetUrl ?>" class="btn btn-outline-secondary">Start Over</a>
    </form>

  <?php elseif ($currentStep == 5): ?>
    <h4>Map controllers to plugs</h4>
    <?php
    $discovered = get_fpp_controllers();
    $python = "/home/fpp/media/plugins/fpp-controller-network-readiness/venv/bin/python3";
    $script = "/home/fpp/media/plugins/fpp-controller-network-readiness/scripts/powercycle.py";
    $plugOutput = @shell_exec("$python $script --list 2>&1");
    $plugs = json_decode($plugOutput, true);
    $plugError = (!is_array($plugs)) ? htmlspecialchars(trim($plugOutput)) : '';
    $plugs = is_array($plugs) ? $plugs : [];
    $rowCount = max(count($discovered), 3);
    ?>
    <form method="post">
      <input type="hidden" name="step" value="5">
      <?php if (empty($discovered)): ?>
        <div class="alert alert-info">No controllers currently discovered. You can still enter IPs manually below.</div>
      <?php endif; ?>
      <?php if (!empty($plugError)): ?>
        <div class="alert alert-danger"><strong>Plug discovery error:</strong><br><pre><?= $plugError ?></pre></div>
      <?php elseif (empty($plugs)): ?>
        <div class="alert alert-warning">No smart plugs discovered. Check your credentials.</div>
      <?php endif; ?>
      <table class="table table-striped">
        <thead><tr><th>Controller (discovered or manual IP)</th><th>Smart Plug</th></tr></thead>
        <tbody>
        <?php for ($i = 0; $i < $rowCount; $i++): ?>
          <tr>
            <td>
              <select name="controllers[]" class="form-control">
                <option value="">-- select or type below --</option>
                <?php foreach ($discovered as $ctrl): ?>
                  <option value="<?= htmlspecialchars($ctrl['ip']) ?>"><?= htmlspecialchars($ctrl['label']) ?></option>
                <?php endforeach; ?>
              </select>
              <input type="text" name="controllers_manual[]" class="form-control mt-1" placeholder="or enter IP manually (e.g. 192.168.10.7)" style="margin-top:4px;">
            </td>
            <td>
              <select name="plugs[]" class="form-control">
                <option value="">-- select plug --</option>
                <?php foreach ($plugs as $name): ?>
                  <option value="<?= htmlspecialchars($name) ?>"><?= htmlspecialchars($name) ?></option>
                <?php endforeach; ?>
              </select>
            </td>
          </tr>
        <?php endfor; ?>
        </tbody>
      </table>
      <p class="text-muted">You can leave extra rows blank. Manual IPs override the dropdown if filled.</p>
      <div class="form-group">
        <label>Off time (seconds)</label>
        <input type="number" name="off_secs" class="form-control" value="<?= $config['off_secs'] ?? 15 ?>">
      </div>
      <div class="form-group">
        <label>Boot wait (seconds)</label>
        <input type="number" name="boot_wait" class="form-control" value="<?= $config['boot_wait'] ?? 120 ?>">
      </div>
      <div class="form-group">
        <label>Max attempts</label>
        <input type="number" name="max_attempts" class="form-control" value="<?= $config['max_attempts'] ?? 8 ?>">
      </div>
      <button type="submit" name="action" value="back" class="btn btn-secondary">Back</button>
      <button type="submit" class="btn btn-primary">Save & Finish</button>
      <a href="<?= $resetUrl ?>" class="btn btn-outline-secondary">Start Over</a>
    </form>

  <?php elseif ($currentStep == 6): ?>
    <h4>Setup complete</h4>
    <p>Your configuration has been saved.</p>
    <ul>
      <li>Brands: <?= implode(', ', $config['brands'] ?? []) ?></li>
      <li>Mappings saved: <?= substr_count(trim($config['mappings'] ?? ''), "\n") + (trim($config['mappings'] ?? '') ? 1 : 0) ?></li>
    </ul>
    <p>Add a Script item to your startup playlist that runs:</p>
    <pre>controller_network_readiness.sh</pre>
    <p>This wrapper was created in your regular Scripts folder for easy selection.</p>
    <p>Logs: <code>/home/fpp/media/logs/controller_network_readiness.log</code></p>
    <a href="<?= $resetUrl ?>" class="btn btn-secondary">Start Over</a>
  <?php endif; ?>
</div>
