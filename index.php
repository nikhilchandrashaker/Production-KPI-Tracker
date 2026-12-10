<?php
// Production KPI Tracker: log runs, compute KPIs, flag data discrepancies.
$db = new PDO('sqlite:' . __DIR__ . '/production.db');
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->exec(file_get_contents(__DIR__ . '/schema.sql'));
$errors = []; $saved = false;

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
  $f = array_map('trim', $_POST);
  foreach (['planned_units','good_units','scrap_units','run_minutes','downtime_minutes'] as $k)
    if (!ctype_digit($f[$k] ?? '')) $errors[] = "$k must be a whole number.";
  if (!$errors) {
    if ((int)$f['downtime_minutes'] > (int)$f['run_minutes']) $errors[] = 'Downtime cannot exceed run time.';
    $op = ((int)$f['run_minutes'] - (int)$f['downtime_minutes']) * 60;
    $units = (int)$f['good_units'] + (int)$f['scrap_units'];
    if ($op > 0 && $units * (float)$f['ideal_cycle_sec'] > $op) $errors[] = 'Units exceed what the line can make at its ideal cycle time. Check the counts.';
  }
  if (!$errors) {
    $db->prepare('INSERT INTO runs (run_date,shift,line,part_no,planned_units,good_units,scrap_units,run_minutes,downtime_minutes,ideal_cycle_sec) VALUES (?,?,?,?,?,?,?,?,?,?)')
       ->execute([$f['run_date'],$f['shift'],$f['line'],$f['part_no'],$f['planned_units'],$f['good_units'],$f['scrap_units'],$f['run_minutes'],$f['downtime_minutes'],$f['ideal_cycle_sec']]);
    $saved = true;
  }
}

$kpiSql = "SUM(good_units) good, SUM(scrap_units) scrap, SUM(planned_units) planned,
  SUM(run_minutes) run, SUM(downtime_minutes) down, SUM((good_units+scrap_units)*ideal_cycle_sec) ideal_sec";
function kpis($r) {
  $op = ($r['run'] - $r['down']) * 60; $total = $r['good'] + $r['scrap'];
  $a = ($r['run'] - $r['down']) / $r['run']; $p = $op ? $r['ideal_sec'] / $op : 0; $q = $total ? $r['good'] / $total : 0;
  return ['throughput' => $r['good'] / ($r['run'] / 60), 'cycle' => $total ? $op / $total : 0,
          'scrap' => 1 - $q, 'attain' => $r['good'] / $r['planned'], 'oee' => $a * $p * $q, 'a'=>$a, 'p'=>$p, 'q'=>$q];
}

if (($_GET['export'] ?? '') === 'csv') {
  header('Content-Type: text/csv'); header('Content-Disposition: attachment; filename="kpi_by_line.csv"');
  $out = fopen('php://output', 'w'); fputcsv($out, ['line','units_per_hr','cycle_sec','scrap_rate','schedule_attainment','oee']);
  foreach ($db->query("SELECT line, $kpiSql FROM runs GROUP BY line") as $r) { $k = kpis($r);
    fputcsv($out, [$r['line'], round($k['throughput'],1), round($k['cycle'],2), round($k['scrap'],4), round($k['attain'],4), round($k['oee'],4)]); }
  exit;
}

$all = $db->query("SELECT $kpiSql FROM runs")->fetch();
$hasData = $all['run'] > 0; $k = $hasData ? kpis($all) : null;
$byLine = $db->query("SELECT line, $kpiSql FROM runs GROUP BY line ORDER BY line")->fetchAll();
$trend = $db->query("SELECT run_date, $kpiSql FROM runs GROUP BY run_date ORDER BY run_date")->fetchAll();
$flags = $db->query("SELECT * FROM runs WHERE (good_units+scrap_units)*ideal_cycle_sec > (run_minutes-downtime_minutes)*60
  OR good_units > planned_units*1.25 ORDER BY run_date DESC LIMIT 10")->fetchAll();
$pct = fn($v) => number_format($v * 100, 1) . '%';
$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES);
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Production KPI Tracker</title>
<link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;600&display=swap" rel="stylesheet">
<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js"></script>
<style>
:root{--steel:#2E3A46;--panel:#F3F5F7;--line:#C9D1D9;--ink:#1C2329;--muted:#5B6773;--amber:#E8A317;--ok:#2F7D5B;color-scheme:light}
@media (prefers-color-scheme:dark){:root{--panel:#1F262D;--line:#36414C;--ink:#E6EBF0;--muted:#9AA7B3;--steel:#141A20;color-scheme:dark}}
*{box-sizing:border-box}body{margin:0;font:15px/1.5 "IBM Plex Sans",system-ui,sans-serif;background:var(--panel);color:var(--ink)}
header{background:var(--steel);color:#fff;padding:20px 24px;border-bottom:4px solid var(--amber)}
header h1{margin:0;font-size:22px}header p{margin:4px 0 0;color:#B8C4CF}
main{max-width:1100px;margin:auto;padding:20px;display:grid;gap:20px}
.kpis{display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:1px;background:var(--line);border:1px solid var(--line)}
.kpi{background:var(--panel);padding:14px}.kpi b{display:block;font-size:26px}.kpi span{color:var(--muted);font-size:13px}
section{border:1px solid var(--line);padding:16px}h2{margin:0 0 12px;font-size:17px}
.grid2{display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:20px}
table{width:100%;border-collapse:collapse}td,th{padding:6px 8px;border-bottom:1px solid var(--line);text-align:left}
.wrap{overflow-x:auto}form{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:10px}
label{font-size:13px;color:var(--muted)}input,select{width:100%;padding:7px;font:inherit;background:transparent;color:var(--ink);border:1px solid var(--line)}
button,.btn{background:var(--steel);color:#fff;border:0;padding:9px 14px;font:inherit;cursor:pointer;text-decoration:none;display:inline-block}
:focus-visible{outline:3px solid var(--amber);outline-offset:2px}
.flag{border-left:4px solid var(--amber)}.msg{padding:10px;border-left:4px solid var(--ok)}.err{border-color:#C0392B}
</style></head><body>
<header><h1>Production KPI Tracker</h1><p>Connector assembly lines, last 30 days</p></header>
<main>
<?php if ($saved): ?><div class="msg">Run saved. KPIs below include it.</div><?php endif; ?>
<?php foreach ($errors as $e): ?><div class="msg err"><?= $h($e) ?></div><?php endforeach; ?>
<?php if (!$hasData): ?><section>No runs logged yet. Run <code>python generate_data.py</code> to load sample data, or log a run below.</section>
<?php else: ?>
<div class="kpis">
  <div class="kpi"><b><?= $pct($k['oee']) ?></b><span>OEE (A <?= $pct($k['a']) ?> × P <?= $pct($k['p']) ?> × Q <?= $pct($k['q']) ?>)</span></div>
  <div class="kpi"><b><?= number_format($k['throughput']) ?></b><span>Good units per hour</span></div>
  <div class="kpi"><b><?= number_format($k['cycle'], 1) ?>s</b><span>Actual cycle time</span></div>
  <div class="kpi"><b><?= $pct($k['scrap']) ?></b><span>Scrap rate</span></div>
  <div class="kpi"><b><?= $pct($k['attain']) ?></b><span>Schedule attainment</span></div>
</div>
<div class="grid2">
  <section><h2>Daily OEE</h2><canvas id="trend" height="200"></canvas></section>
  <section><h2>OEE by line</h2><canvas id="lines" height="200"></canvas></section>
</div>
<section><h2>By line</h2><div class="wrap"><table><tr><th>Line</th><th>Units/hr</th><th>Cycle</th><th>Scrap</th><th>Attainment</th><th>OEE</th></tr>
<?php foreach ($byLine as $r): $x = kpis($r); ?><tr><td><?= $h($r['line']) ?></td><td><?= number_format($x['throughput']) ?></td><td><?= number_format($x['cycle'],1) ?>s</td><td><?= $pct($x['scrap']) ?></td><td><?= $pct($x['attain']) ?></td><td><?= $pct($x['oee']) ?></td></tr><?php endforeach; ?>
</table></div><p><a class="btn" href="?export=csv">Export CSV</a></p></section>
<section class="flag"><h2>Data discrepancies (<?= count($flags) ?>)</h2>
<?php if (!$flags): ?><p>No records exceed line capacity or plan by more than 25%.</p><?php else: ?>
<div class="wrap"><table><tr><th>Date</th><th>Shift</th><th>Line</th><th>Good</th><th>Planned</th><th>Issue</th></tr>
<?php foreach ($flags as $f): $cap = ($f['good_units']+$f['scrap_units'])*$f['ideal_cycle_sec'] > ($f['run_minutes']-$f['downtime_minutes'])*60; ?>
<tr><td><?= $h($f['run_date']) ?></td><td><?= $h($f['shift']) ?></td><td><?= $h($f['line']) ?></td><td><?= $f['good_units'] ?></td><td><?= $f['planned_units'] ?></td><td><?= $cap ? 'Count exceeds line capacity' : 'Over 125% of plan' ?></td></tr>
<?php endforeach; ?></table></div><?php endif; ?></section>
<?php endif; ?>
<section><h2>Log a run</h2><form method="post">
<?php $fields = ['run_date'=>['Date','date',date('Y-m-d')],'part_no'=>['Part number','text','CN-2041'],'planned_units'=>['Planned units','number',''],'good_units'=>['Good units','number',''],'scrap_units'=>['Scrap units','number','0'],'run_minutes'=>['Run minutes','number','480'],'downtime_minutes'=>['Downtime minutes','number','0'],'ideal_cycle_sec'=>['Ideal cycle (s)','number','9']];
foreach ($fields as $n => [$l,$t,$v]): ?><div><label for="<?= $n ?>"><?= $l ?></label><input id="<?= $n ?>" name="<?= $n ?>" type="<?= $t ?>" value="<?= $h($v) ?>" step="any" required></div><?php endforeach; ?>
<div><label for="line">Line</label><select id="line" name="line"><option>Line A</option><option>Line B</option><option>Line C</option></select></div>
<div><label for="shift">Shift</label><select id="shift" name="shift"><option>Day</option><option>Swing</option><option>Night</option></select></div>
<div style="align-self:end"><button type="submit">Save run</button></div></form></section>
</main>
<?php if ($hasData): ?><script>
const c = getComputedStyle(document.documentElement), ink = c.getPropertyValue('--muted');
Chart.defaults.color = ink;
new Chart(trend, {type:'line', data:{labels:<?= json_encode(array_column($trend,'run_date')) ?>, datasets:[{label:'OEE %', data:<?= json_encode(array_map(fn($r)=>round(kpis($r)['oee']*100,1), $trend)) ?>, borderColor:'#E8A317', tension:.2}]}, options:{plugins:{legend:{display:false}}}});
new Chart(lines, {type:'bar', data:{labels:<?= json_encode(array_column($byLine,'line')) ?>, datasets:[{label:'OEE %', data:<?= json_encode(array_map(fn($r)=>round(kpis($r)['oee']*100,1), $byLine)) ?>, backgroundColor:'#4A6378'}]}, options:{plugins:{legend:{display:false}}, scales:{y:{beginAtZero:true,max:100}}}});
</script><?php endif; ?>
</body></html>
