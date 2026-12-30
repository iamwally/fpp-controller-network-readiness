<?php
$configFile = "/home/fpp/media/config/plugin.fpp-controller-network-readiness";
$resetUrl = "plugin.php?plugin=fpp-controller-network-readiness&page=config.php&reset=1";
$runUrl = "plugin.php?plugin=fpp-controller-network-readiness&page=config.php&run=1";
$logFile = "/home/fpp/media/logs/controller_network_readiness.log";

function load_config($file) {
    if (!file_exists($file)) return [];
    $data = json_decode(file_get_contents($file), true);
    return is_array($data) ? $data : [];
}
function save_config($file, $data) {
    file_put_contents($file, json_encode($data, JSON_PRETTY_PRINT));
}

$config = load_config($configFile);

if (isset($_GET['run'])) {
    $python = "/home/fpp/media/plugins/fpp-controller-network-readiness/venv/bin/python3";
    $script = "/home/fpp/media/plugins/fpp-controller-network-readiness/scripts/powercycle.py";
    $config['last_manual_run'] = date('Y-m-d H:i:s');
    $config['last_manual_running'] = true;
    $config['last_manual_output'] = "Starting manual check...\n";
    save_config($configFile, $config);
    exec("nohup $python $script --manual > /tmp/cnr_manual.out 2>&1 &");
    header("Location: plugin.php?plugin=fpp-controller-network-readiness&page=config.php");
    exit;
}

if (isset($_GET['reset'])) {
    $config = ['wizard_step' => 1];
    save_config($configFile, $config);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['step'])) {
    $config = load_config($configFile);
    $step = (int)$_POST['step'];
    $action = $_POST['action'] ?? 'next';
    if ($action === 'back') {
        $config['wizard_step'] = max(1, $step - 1);
    } else {
        switch ($step) {
            case 1: $config['multi_brand'] = ($_POST['multi_brand'] ?? 'no') === 'yes'; $config['wizard_step'] = 2; break;
            case 2: $config['brands'] = $_POST['brands'] ?? []; $config['wizard_step'] = 3; break;
            case 3: $config['credentials'] = $_POST['credentials'] ?? []; $config['kasa_mode'] = $_POST['kasa_mode'] ?? 'cloud'; $config['wizard_step'] = 4; break;
            case 4: $config['wizard_step'] = 5; break;
            case 5:
                $lines = [];
                foreach (($_POST['controllers'] ?? []) as $i => $ctrl) {
                    $manual = trim($_POST['controllers_manual'][$i] ?? '');
                    $ctrl = trim($manual ?: $ctrl);
                    $plug = trim($_POST['plugs'][$i] ?? '');
                    if ($ctrl && $plug) $lines[] = "$ctrl=$plug";
                }
                $config['mappings'] = implode("\n", $lines);
                $config['off_secs'] = (int)($_POST['off_secs'] ?? 15);
                $config['boot_wait'] = (int)($_POST['boot_wait'] ?? 120);
                $config['max_attempts'] = (int)($_POST['max_attempts'] ?? 8);
                $config['wizard_step'] = 6;
                break;
            case 6: $config['wizard_complete'] = true; break;
        }
    }
    save_config($configFile, $config);
}
$currentStep = $config['wizard_step'] ?? 1;

$isRunning = !empty($config['last_manual_running']);
$logTail = '';
if ($isRunning && file_exists($logFile)) {
    $logTail = shell_exec("tail -n 150 " . escapeshellarg($logFile));
    if (strpos($logTail, "Run finished (MANUAL)") !== false) {
        $config['last_manual_running'] = false;
        $config['last_manual_output'] = $logTail;
        save_config($configFile, $config);
        $isRunning = false;
    }
}

function get_fpp_controllers() {
    $json = @file_get_contents("http://127.0.0.1/api/fppd/multiSyncSystems", false, stream_context_create(['http'=>['timeout'=>3]]));
    if (!$json) return [];
    $data = json_decode($json, true);
    $list = [];
    foreach (($data['systems'] ?? []) as $sys) {
        $ip = $sys['address'] ?? '';
        $host = $sys['hostname'] ?? $ip;
        if ($ip) $list[] = ['ip'=>$ip, 'label'=>"$host ($ip)"];
    }
    return $list;
}

if ($isRunning) {
    echo '<meta http-equiv="refresh" content="5">';
}
?>
<div class="container">
  <h2>Controller Network Readiness</h2>
  <p>Step <?= $currentStep ?> of 6</p><hr>
  <?php if ($currentStep == 1): ?>
    <h4>Do you use more than one brand of smart plug?</h4>
    <form method="post"><input type="hidden" name="step" value="1">
      <div class="form-check"><input type="radio" name="multi_brand" value="no" <?= empty($config['multi_brand'])?'checked':'' ?>> No, just one brand</div>
      <div class="form-check"><input type="radio" name="multi_brand" value="yes" <?= !empty($config['multi_brand'])?'checked':'' ?>> Yes, multiple brands</div>
      <br><button class="btn btn-primary">Next</button> <a href="<?= $resetUrl ?>" class="btn btn-secondary">Start Over</a>
    </form>
  <?php elseif ($currentStep == 2): ?>
    <h4>Select your smart plug brand(s)</h4>
    <form method="post"><input type="hidden" name="step" value="2">
      <?php $sel = $config['brands'] ?? ['wyze']; ?>
      <div class="form-check"><input type="checkbox" name="brands[]" value="wyze" <?= in_array('wyze',$sel)?'checked':'' ?>> Wyze</div>
      <div class="form-check"><input type="checkbox" name="brands[]" value="kasa" <?= in_array('kasa',$sel)?'checked':'' ?>> TP-Link / Kasa</div>
      <br><button name="action" value="back" class="btn btn-secondary">Back</button>
      <button class="btn btn-primary">Next</button>
      <a href="<?= $resetUrl ?>" class="btn btn-outline-secondary">Start Over</a>
    </form>
  <?php elseif ($currentStep == 3): ?>
    <h4>Enter credentials</h4>
    <form method="post"><input type="hidden" name="step" value="3">
      <?php foreach (($config['brands'] ?? ['wyze']) as $brand): ?>
        <h5><?= ucfirst($brand) ?></h5>
        <?php if ($brand === 'wyze'): ?>
          <div class="alert alert-info">
            <strong>Get your Wyze API credentials:</strong><br>
            1. Go to <a href="https://developer-api-console.wyze.com/" target="_blank">https://developer-api-console.wyze.com/</a><br>
            2. Log in and create an API key<br>
            3. Copy the <strong>API Key</strong> (60 chars) and <strong>Key ID</strong> (36 chars)
          </div>
          <label>Email</label><input name="credentials[wyze][email]" class="form-control" value="<?= htmlspecialchars($config['credentials']['wyze']['email'] ?? '') ?>">
          <label>Password</label><input type="password" name="credentials[wyze][password]" class="form-control" value="<?= htmlspecialchars($config['credentials']['wyze']['password'] ?? '') ?>">
          <label>API Key (60 characters)</label><input name="credentials[wyze][api_key]" class="form-control" value="<?= htmlspecialchars($config['credentials']['wyze']['api_key'] ?? '') ?>">
          <label>Key ID (36 characters)</label><input name="credentials[wyze][key_id]" class="form-control" value="<?= htmlspecialchars($config['credentials']['wyze']['key_id'] ?? '') ?>">
        <?php elseif ($brand === 'kasa'): ?>
          <div class="alert alert-info">
            Use the same email and password from the Kasa app.<br>
            Choose <strong>Local</strong> if plugs are on the same network as FPP, or <strong>Cloud</strong> if they are on a different network.
          </div>
          <label>Connection</label><br>
          <input type="radio" name="kasa_mode" value="local" <?= ($config['kasa_mode']??'cloud')==='local'?'checked':'' ?>> Local (same network)
          <input type="radio" name="kasa_mode" value="cloud" <?= ($config['kasa_mode']??'cloud')==='cloud'?'checked':'' ?>> Cloud (any network)<br>
          <label>Email</label><input name="credentials[kasa][email]" class="form-control" value="<?= htmlspecialchars($config['credentials']['kasa']['email'] ?? '') ?>">
          <label>Password</label><input type="password" name="credentials[kasa][password]" class="form-control" value="<?= htmlspecialchars($config['credentials']['kasa']['password'] ?? '') ?>">
        <?php endif; ?>
      <?php endforeach; ?>
      <br><button name="action" value="back" class="btn btn-secondary">Back</button>
      <button class="btn btn-primary">Next</button>
      <a href="<?= $resetUrl ?>" class="btn btn-outline-secondary">Start Over</a>
    </form>
  <?php elseif ($currentStep == 4): ?>
    <h4>Ready to map controllers</h4>
    <p>Next step will discover controllers and plugs.</p>
    <form method="post"><input type="hidden" name="step" value="4">
      <button name="action" value="back" class="btn btn-secondary">Back</button>
      <button class="btn btn-primary">Next</button>
      <a href="<?= $resetUrl ?>" class="btn btn-outline-secondary">Start Over</a>
    </form>
  <?php elseif ($currentStep == 5): ?>
    <h4>Map controllers to plugs</h4>
    <?php
    $discovered = get_fpp_controllers();
    $py = "/home/fpp/media/plugins/fpp-controller-network-readiness/venv/bin/python3";
    $sc = "/home/fpp/media/plugins/fpp-controller-network-readiness/scripts/powercycle.py";
    $out = @shell_exec("$py $sc --list 2>&1");
    $plugs = json_decode($out, true) ?: [];
    ?>
    <form method="post"><input type="hidden" name="step" value="5">
      <?php if (!$discovered): ?><div class="alert alert-info">No controllers discovered. Enter IPs manually.</div><?php endif; ?>
      <?php if (!$plugs && $out): ?><div class="alert alert-danger"><pre><?= htmlspecialchars($out) ?></pre></div><?php endif; ?>
      <table class="table"><tr><th>Controller</th><th>Smart Plug</th></tr>
      <?php for ($i=0; $i<max(count($discovered),3); $i++): ?>
        <tr>
          <td>
            <select name="controllers[]" class="form-control">
              <option value="">-- select --</option>
              <?php foreach ($discovered as $c): ?><option value="<?= $c['ip'] ?>"><?= htmlspecialchars($c['label']) ?></option><?php endforeach; ?>
            </select>
            <input name="controllers_manual[]" class="form-control mt-1" placeholder="or type IP">
          </td>
          <td>
            <select name="plugs[]" class="form-control">
              <option value="">-- select plug --</option>
              <?php foreach ($plugs as $n): ?><option value="<?= htmlspecialchars($n) ?>"><?= htmlspecialchars($n) ?></option><?php endforeach; ?>
            </select>
          </td>
        </tr>
      <?php endfor; ?>
      </table>
      <label>Off seconds</label><input type="number" name="off_secs" value="<?= $config['off_secs']??15 ?>" class="form-control">
      <label>Boot wait</label><input type="number" name="boot_wait" value="<?= $config['boot_wait']??120 ?>" class="form-control">
      <label>Max attempts</label><input type="number" name="max_attempts" value="<?= $config['max_attempts']??8 ?>" class="form-control">
      <br><button name="action" value="back" class="btn btn-secondary">Back</button>
      <button class="btn btn-primary">Save & Finish</button>
      <a href="<?= $resetUrl ?>" class="btn btn-outline-secondary">Start Over</a>
    </form>
  <?php else: ?>
    <h4>Setup complete</h4>
    <p>Mappings: <?= substr_count(trim($config['mappings']??''),"\n")+1 ?></p>
    <a href="<?= $runUrl ?>" class="btn btn-success btn-lg">Check Controllers Now</a>
    <?php if ($isRunning): ?>
      <div class="alert alert-warning mt-3">Manual check is running... (page will refresh automatically)</div>
    <?php endif; ?>
    <?php if (!empty($logTail) || !empty($config['last_manual_output'])): ?>
      <div class="alert alert-info mt-3">
        <strong>Last manual check:</strong> <?= htmlspecialchars($config['last_manual_run'] ?? '') ?>
      </div>
      <pre style="max-height: 600px; overflow: auto; white-space: pre-wrap; background: #ffffff; color: #000000; border: 1px solid #ccc; padding: 10px; font-family: monospace;"><?= htmlspecialchars($logTail ?: ($config['last_manual_output'] ?? '')) ?></pre>
    <?php endif; ?>
    <p>Or add <code>controller_network_readiness.sh</code> to your startup playlist.</p>
    <p>Logs: <code>/home/fpp/media/logs/controller_network_readiness.log</code></p>
    <a href="<?= $resetUrl ?>" class="btn btn-secondary mt-3">Start Over</a>
  <?php endif; ?>
</div>
