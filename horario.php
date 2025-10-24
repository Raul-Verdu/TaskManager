<?php
// horario.php
// Horario de clases basado en subjects (BD) + schedule.json
// Muestra SOLO el nombre de la asignatura en su color
// Incluye descanso común todos los días según "break" en el JSON

session_start();
require_once __DIR__ . '/db.php'; // conexión PDO que ya tienes

// ---------- Helpers ----------
function esc($s): string {
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function is_logged_in(): bool {
    return isset($_SESSION['user_id']);
}
function current_user_name(): string {
    return isset($_SESSION['user_name']) ? (string)$_SESSION['user_name'] : '';
}

function nav_bar(string $active = 'horario'): string {
    $auth = is_logged_in()
        ? '<div class="auth">👋 ' . esc(current_user_name()) . ' · <a href="?action=logout" class="btn btn-ghost">Salir</a></div>'
        : '<div class="auth"><a href="?action=login" class="btn btn-ghost">Entrar</a> <a href="?action=register" class="btn">Registro</a></div>';

    $tareasClass  = 'nav-link' . ($active === 'tareas'  ? ' active' : '');
    $horarioClass = 'nav-link' . ($active === 'horario' ? ' active' : '');

    return '
    <div class="topbar card">
        <div class="topbar-left">
            <div class="app-title">🗓️ Horario de clases</div>
            <nav class="nav-main">
                <a class="'.$tareasClass.'" href="index.php">Tareas</a>
                <a class="'.$horarioClass.'" href="horario.php">Horario</a>
            </nav>
        </div>
        '.$auth.'
    </div>';
}

// ---------- Estilos ----------
function styles(): string {
    return <<<CSS
:root {
    --bg:#0b0e14;
    --card:#121826;
    --muted:#9aa4b2;
    --text:#e5e7eb;
    --accent:#4f46e5;
}
*{box-sizing:border-box}
body{
    margin:0;
    font-family:system-ui,-apple-system,Segoe UI,Roboto,Ubuntu,Arial,sans-serif;
    background:var(--bg);
    color:var(--text);
}
.container{
    max-width:1100px;
    margin:0 auto;
    padding:16px;
}
.topbar{
    display:flex;
    justify-content:space-between;
    align-items:center;
}
.card{
    background:var(--card);
    border:1px solid #23293a;
    border-radius:12px;
    padding:16px;
    box-shadow:0 8px 24px rgba(0,0,0,.25);
    margin:12px 0;
}
.btn{
    display:inline-block;
    background:var(--accent);
    color:#fff;
    padding:8px 12px;
    border-radius:10px;
    text-decoration:none;
    border:none;
    cursor:pointer;
}
.btn:hover{opacity:.9}
.btn-ghost{
    background:transparent;
    border:1px solid #2a3247;
    color:#fff;
    padding:8px 12px;
    border-radius:10px;
    cursor:pointer;
    text-decoration:none;
}
.auth{
    display:flex;
    align-items:center;
    gap:12px;
}
.muted{color:var(--muted)}

/* ---------- Grid horario ---------- */

.schedule-wrapper{
    overflow-x:auto;
}
.schedule-grid{
    display:grid;
    grid-template-columns:90px repeat(5,1fr); /* hora + L-V */
    min-width:700px;
    border:1px solid #23293a;
    border-radius:12px;
    background:var(--card);
    box-shadow:0 8px 24px rgba(0,0,0,.25);
}

/* Celdas generales */
.schedule-header,
.schedule-time,
.schedule-cell{
    padding:12px;
    border-bottom:1px solid #2a3247;
    border-right:1px solid #2a3247;
    font-size:14px;
    line-height:1.3;
    min-height:70px;
    display:flex;
    flex-direction:column;
    justify-content:center;
    text-align:center;
}

/* Encabezado */
.schedule-header{
    font-weight:600;
    background:#0e1422;
    color:var(--text);
}

/* Columna hora */
.schedule-time{
    background:#0e1422;
    color:var(--muted);
    font-weight:600;
    min-width:90px;
}

/* Quitar borde de última columna en cada fila */
.schedule-grid > *:nth-child(6n){
    border-right:none;
}

/* Asignaturas */
.class-name{
    font-weight:600;
    font-size:14px;
    line-height:1.2;
}

/* Descanso */
.recreo{
    font-style:italic;
    color:var(--muted);
    font-size:13px;
    line-height:1.3;
    width:100%;
    text-align:center;
}

/* Leyenda */
.legend-card h3{
    margin-top:0;
}
.legend-list{
    display:flex;
    flex-wrap:wrap;
    gap:12px;
}
.legend-item{
    display:flex;
    align-items:center;
    gap:8px;
    background:var(--card);
    border:1px solid #2a3247;
    border-radius:10px;
    padding:8px 12px;
    font-size:14px;
    line-height:1.2;
}
.legend-color{
    width:12px;
    height:12px;
    border-radius:4px;
}

.topbar{
    display:flex;
    justify-content:space-between;
    align-items:flex-start;
    flex-wrap:wrap;
    gap:12px;
}
.topbar-left{
    display:flex;
    flex-direction:column;
    gap:8px;
}
.app-title{
    font-size:16px;
    font-weight:600;
    line-height:1.2;
    color:var(--text);
    display:flex;
    align-items:center;
    gap:6px;
}
.nav-main{
    display:flex;
    flex-wrap:wrap;
    gap:8px;
}
.nav-link{
    display:inline-block;
    padding:6px 10px;
    border-radius:8px;
    background:transparent;
    border:1px solid #2a3247;
    color:#d1d5db;
    font-size:14px;
    line-height:1.2;
    text-decoration:none;
}
.nav-link:hover{
    background:#1e2538;
}
.nav-link.active{
    background:var(--accent);
    border:1px solid var(--accent);
    color:#fff;
    font-weight:600;
}
.auth{
    display:flex;
    align-items:center;
    gap:12px;
}

/* Responsive */
@media(max-width:600px){
    .schedule-header,
    .schedule-time{
        font-size:12px;
        padding:8px;
    }
    .schedule-cell{
        font-size:13px;
        padding:8px;
        min-height:60px;
    }
}
CSS;
}

function page(string $title, string $body): string {
    $css = styles();
    return "<!doctype html><html lang='es'><head>
<meta charset='utf-8'>
<meta name='viewport' content='width=device-width,initial-scale=1'>
<title>" . esc($title) . "</title>
<style>{$css}</style>
</head><body>
<main class='container'>
  {$body}
</main>
</body></html>";
}

// ---------- CARGA SUBJECTS DESDE BD ----------
$subjectsStmt = $pdo->query("
    SELECT id, name, color
    FROM subjects
    ORDER BY name
");
$subjectsRaw = $subjectsStmt->fetchAll(PDO::FETCH_ASSOC);

$subjectsById = [];
foreach ($subjectsRaw as $s) {
    $subjectsById[(int)$s['id']] = [
        'name'  => $s['name'],
        'color' => $s['color'] ?: '#6366F1'
    ];
}

// ---------- CARGA schedule.json ----------
$jsonPath = __DIR__ . '/schedule.json';
if (!file_exists($jsonPath)) {
    $scheduleData = [
        'days' => [
            '1' => 'Lunes',
            '2' => 'Martes',
            '3' => 'Miércoles',
            '4' => 'Jueves',
            '5' => 'Viernes'
        ],
        'break' => [
            'start' => '11:40',
            'end'   => '12:10',
            'label' => 'Recreo'
        ],
        'timeSlots' => []
    ];
} else {
    $scheduleJson = file_get_contents($jsonPath);
    $scheduleData = json_decode($scheduleJson, true);
    if (!is_array($scheduleData)) {
        $scheduleData = [
            'days' => [
                '1' => 'Lunes',
                '2' => 'Martes',
                '3' => 'Miércoles',
                '4' => 'Jueves',
                '5' => 'Viernes'
            ],
            'break' => [
                'start' => '11:40',
                'end'   => '12:10',
                'label' => 'Recreo'
            ],
            'timeSlots' => []
        ];
    }
}

// Días que mostramos (L-V)
$dayNames = [];
foreach ($scheduleData['days'] as $dayNum => $dayLabel) {
    $d = (int)$dayNum;
    if ($d >= 1 && $d <= 5) {
        $dayNames[$d] = $dayLabel;
    }
}

// Info de descanso global
$breakStart = $scheduleData['break']['start'] ?? null;
$breakEnd   = $scheduleData['break']['end']   ?? null;
$breakLabel = $scheduleData['break']['label'] ?? 'Descanso';

// Ordenamos los tramos horarios por hora de inicio
$timeSlots = $scheduleData['timeSlots'] ?? [];
usort($timeSlots, function($a, $b){
    return strcmp($a['start'] ?? '', $b['start'] ?? '');
});

// Para la leyenda, guardamos qué asignaturas hemos usado
$legendUsed = []; // subject_id => true

// ---------- RENDER DEL GRID ----------
$schedule_html  = '<div class="card"><div class="schedule-wrapper">';
$schedule_html .= '<div class="schedule-grid">';

// Cabecera
$schedule_html .= '<div class="schedule-header">Hora</div>';
foreach ($dayNames as $dayNum => $dayLabel) {
    $schedule_html .= '<div class="schedule-header">'.esc($dayLabel).'</div>';
}

// Cada franja
foreach ($timeSlots as $slot) {
    $start   = $slot['start'] ?? '';
    $end     = $slot['end']   ?? '';
    $classes = $slot['classes'] ?? [];

    // Celda de la hora
    $schedule_html .= '<div class="schedule-time">'
        . esc($start) . '<br>' . esc($end)
        . '</div>';

    // ¿Esta franja coincide con el descanso global?
    $isBreak = ($breakStart === $start && $breakEnd === $end);

    foreach ($dayNames as $dayNum => $dayLabel) {
        if ($isBreak) {
            // Pintar la misma celda "Recreo" en todas las columnas
            $schedule_html .= '<div class="schedule-cell"><div class="recreo">'
                            . esc($breakLabel)
                            . '</div></div>';
            continue;
        }

        // Si no es descanso: buscamos asignatura
        $info = $classes[(string)$dayNum] ?? $classes[$dayNum] ?? null;

        if ($info && isset($info['subject_id']) && $info['subject_id'] !== null) {
            $sid = (int)$info['subject_id'];
            $legendUsed[$sid] = true;

            $subjectName  = $subjectsById[$sid]['name']  ?? ('Asignatura '.$sid);
            $subjectColor = $subjectsById[$sid]['color'] ?? '#6366F1';

            $schedule_html .= '<div class="schedule-cell">'
                            . '<div class="class-name" style="color:' . esc($subjectColor) . '">'
                                . esc($subjectName)
                            . '</div>'
                            . '</div>';
        } else {
            $schedule_html .= '<div class="schedule-cell muted">—</div>';
        }
    }
}

$schedule_html .= '</div>'; // .schedule-grid
$schedule_html .= '</div></div>'; // .schedule-wrapper + .card

// ---------- LEYENDA ----------
$legend_html = '<div class="legend-card card"><h3>Asignaturas</h3><div class="legend-list">';

if (count($legendUsed) === 0) {
    $legend_html .= '<p class="muted">Todavía no hay asignaturas en el horario.</p>';
} else {
    foreach ($legendUsed as $sid => $_on) {
        if (!isset($subjectsById[$sid])) {
            $legend_html .= '<div class="legend-item">'
                          . '<span class="legend-color" style="background:#6366F1"></span>'
                          . '<span>Asignatura ' . esc($sid) . '</span>'
                          . '</div>';
            continue;
        }
        $subj = $subjectsById[$sid];
        $legend_html .= '<div class="legend-item">'
                      . '<span class="legend-color" style="background:' . esc($subj['color']) . '"></span>'
                      . '<span>' . esc($subj['name']) . '</span>'
                      . '</div>';
    }
}
$legend_html .= '</div></div>';

// ---------- OUTPUT ----------
$body  = nav_bar('horario');
$body .= $schedule_html;
$body .= $legend_html;

echo page('Horario de clases', $body);
