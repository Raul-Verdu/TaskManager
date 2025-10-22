<?php
// horario.php (versión BD) — Muestra el horario con colores por asignatura usando MySQL
declare(strict_types=1);
require __DIR__ . '/db.php';

// Mapa de días: 0=Domingo ... 6=Sábado (para facilitar índices/orden)
$daysMap = [
  1 => 'Lunes',
  2 => 'Martes',
  3 => 'Miércoles',
  4 => 'Jueves',
  5 => 'Viernes',
  6 => 'Sábado',
  0 => 'Domingo',
];
$orderedDays = [1,2,3,4,5,6,0]; // Lunes primero
$hours = range(8, 20); // 08:00–20:00

// Cargar asignaturas (id, name, color)
$subjects = [];
$stmt = $pdo->query("SELECT id, name, color FROM subjects ORDER BY name");
foreach ($stmt as $row) {
  $subjects[(int)$row['id']] = [
    'name'  => $row['name'],
    'color' => $row['color'],
  ];
}

// Cargar eventos con JOIN para traer nombre y color
$sql = "SELECT sch.day, sch.start_time, sch.end_time, sch.location, sch.notes,
               subj.name AS subject_name, subj.color AS subject_color
        FROM schedule sch
        JOIN subjects subj ON subj.id = sch.subject_id
        ORDER BY FIELD(sch.day, 1,2,3,4,5,6,0), sch.start_time";
$rows = $pdo->query($sql)->fetchAll();

// Reagrupar por día -> hora
$schedule = [];
foreach ($orderedDays as $d) { $schedule[$d] = []; }
foreach ($rows as $r) {
  $d = (int)$r['day'];
  // Normalizar a 'HH' para agrupar visualmente por bloque
  $h = (int)explode(':', $r['start_time'])[0];
  $schedule[$d][$h][] = $r;
}

// Helpers
function esc($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

function hex2rgba(string $hex, float $alpha = 0.18): string {
  $hex = ltrim(trim($hex), '#');
  if (strlen($hex) === 3) { // #abc -> aabbcc
    $hex = "{$hex[0]}{$hex[0]}{$hex[1]}{$hex[1]}{$hex[2]}{$hex[2]}";
  }
  if (!preg_match('/^[0-9a-fA-F]{6}$/', $hex)) return "rgba(78,161,255,0.18)";
  $r = hexdec(substr($hex, 0, 2));
  $g = hexdec(substr($hex, 2, 2));
  $b = hexdec(substr($hex, 4, 2));
  return "rgba({$r}, {$g}, {$b}, {$alpha})";
}
?>
<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Horario</title>
  <link rel="stylesheet" href="styles.css?v=<?php echo time(); ?>">
  <style>
    /* Ajustes mínimos para color por asignatura */
    .event{ position: relative; }
    .event::before{
      content:"";
      position:absolute; inset:0;
      border-radius:10px;
      border:1px solid rgba(255,255,255,.12);
    }
    .event .dot{
      width:.7rem;height:.7rem;border-radius:999px;
      border:1px solid rgba(255,255,255,.22);
      display:inline-block; margin-right:.4rem; vertical-align:middle;
    }
  </style>
</head>
<body>
  <div class="container">
    <header class="header">
      <div class="title">📅 Horario</div>
      <div class="badge">BD</div>
      <div style="margin-left:auto" class="controls">
        <a class="btn" href="index.php">← Volver</a>
      </div>
    </header>

    <div class="card" style="margin-bottom:1rem">
      <div class="card-header">
        <strong>Leyenda</strong>
      </div>
      <div class="card-body grid" style="grid-template-columns: repeat(auto-fill,minmax(220px,1fr));">
        <?php foreach ($subjects as $sid => $info): 
          $bg = hex2rgba($info['color'], 0.28);
          $bd = $info['color'];
        ?>
          <div class="badge" style="display:flex;align-items:center;gap:.5rem;background:<?php echo esc($bg); ?>;border-color:<?php echo esc($bd); ?>;">
            <span class="dot" style="background:<?php echo esc($info['color']); ?>"></span>
            <span style="font-weight:600"><?php echo esc($info['name']); ?></span>
            <span style="opacity:.8"><?php echo esc($info['color']); ?></span>
          </div>
        <?php endforeach; ?>
      </div>
    </div>

    <div class="card">
      <div class="card-header">
        <div><strong>Semana</strong> <span class="badge">08:00–20:00</span></div>
        <div class="controls">
          <label class="select">Primer día
            <select id="firstDay" onchange="toggleFirstDay()">
              <option value="Lunes">Lunes</option>
              <option value="Domingo">Domingo</option>
            </select>
          </label>
        </div>
      </div>
      <div class="card-body schedule">
        <div class="schedule-grid" id="grid">
          <!-- Header row -->
          <div class="cell header time">Hora</div>
          <?php foreach ($orderedDays as $dkey): ?>
            <div class="cell header"><?php echo esc($daysMap[$dkey]); ?></div>
          <?php endforeach; ?>

          <!-- Rows by hour -->
          <?php foreach ($hours as $h): ?>
            <div class="cell time"><?php echo sprintf('%02d:00', $h); ?></div>
            <?php foreach ($orderedDays as $dkey): ?>
              <div class="cell">
                <?php if (!empty($schedule[$dkey][$h])): ?>
                  <?php foreach ($schedule[$dkey][$h] as $evt): 
                    $bg = hex2rgba($evt['subject_color'], 0.18);
                    $bd = $evt['subject_color'];
                  ?>
                    <div class="event" style="background:<?php echo esc($bg); ?>; border-color:<?php echo esc($bd); ?>;">
                      <div class="name">
                        <span class="dot" style="background:<?php echo esc($bd); ?>"></span>
                        <?php echo esc($evt['subject_name']); ?>
                      </div>
                      <div class="meta">
                        <?php echo esc(substr($evt['start_time'],0,5) . '–' . substr($evt['end_time'],0,5)); ?>
                        <?php if (!empty($evt['location'])): ?>
                          · <?php echo esc($evt['location']); ?>
                        <?php endif; ?>
                      </div>
                      <?php if (!empty($evt['notes'])): ?>
                        <div class="meta"><?php echo esc($evt['notes']); ?></div>
                      <?php endif; ?>
                    </div>
                  <?php endforeach; ?>
                <?php endif; ?>
              </div>
            <?php endforeach; ?>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
  </div>

<script>
function toggleFirstDay(){
  const sel = document.getElementById('firstDay');
  const first = sel.value;
  const grid = document.getElementById('grid');
  const headers = Array.from(grid.querySelectorAll('.cell.header'));
  const days = headers.slice(1).map(h => h.textContent.trim());
  if(first === 'Domingo' && days[0] !== 'Domingo'){
    reorderColumns(['Hora','Domingo','Lunes','Martes','Miércoles','Jueves','Viernes','Sábado']);
  }else if(first === 'Lunes' && days[0] !== 'Lunes'){
    reorderColumns(['Hora','Lunes','Martes','Miércoles','Jueves','Viernes','Sábado','Domingo']);
  }
}

function reorderColumns(order){
  const grid = document.getElementById('grid');
  const rows = [];
  let row = [];
  Array.from(grid.children).forEach((cell, idx) => {
    row.push(cell.cloneNode(true));
    if ((idx % 8) === 7){ rows.push(row); row = []; }
  });
  if(row.length) rows.push(row);

  const header = rows[0];
  const mapIdx = order.map(label => header.findIndex(c => c.textContent.trim() === label));
  const newChildren = [];
  rows.forEach(r => {
    mapIdx.forEach(i => newChildren.push(r[i].cloneNode(true)));
  });

  grid.innerHTML = '';
  newChildren.forEach(c => grid.appendChild(c));
}
</script>
</body>
</html>
