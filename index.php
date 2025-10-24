<?php
// tasks_app.php — Simple Task Tracker with subjects, users, private completions and average time
// Author: ChatGPT
// Requirements: PHP 8+, MySQL 5.7+/MariaDB 10+, PDO
// ----------------------------------------------------
// 1) Configure DB credentials below
// 2) Upload this single file to your server
// 3) Visit ?action=install once to create tables (then delete or protect the route)
// 4) Register first user, add subjects and tasks, and start tracking

//----------------------------------------------------
// CONFIG
//----------------------------------------------------
//----------------------------------------------------
// BOOTSTRAP
//----------------------------------------------------
session_start();
header('Content-Type: text/html; charset=utf-8');
require('db.php');
env_check();
$action = $_GET['action'] ?? 'home';

//----------------------------------------------------
// ROUTER
//----------------------------------------------------
switch ($action) {
    case 'install':
        handle_install($pdo);
        break;
    case 'register':
        handle_register($pdo);
        break;
    case 'login':
        handle_login($pdo);
        break;
    case 'logout':
        handle_logout();
        break;
    case 'add_subject':
        require_login();
        handle_add_subject($pdo);
        break;
    case 'add_task':
        require_login();
        handle_add_task($pdo);
        break;
    case 'edit_task': // NEW: editar tareas
        require_login();
        handle_edit_task($pdo);
        break;
    case 'complete_task':
        require_login();
        handle_complete_task($pdo);
        break;
    case 'uncomplete_task':
        require_login();
        handle_uncomplete_task($pdo);
        break;
    case 'filter_tasks':
        handle_filter_tasks($pdo);
        break;
    default:
        handle_home($pdo);
}

//----------------------------------------------------
// HANDLERS
//----------------------------------------------------
function handle_install(PDO $pdo): void {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        try {
            $pdo->beginTransaction();
            $pdo->exec("CREATE TABLE IF NOT EXISTS users (
                id INT AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(100) NOT NULL UNIQUE,
                password_hash VARCHAR(255) NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

            $pdo->exec("CREATE TABLE IF NOT EXISTS subjects (
                id INT AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(150) NOT NULL,
                email VARCHAR(150) DEFAULT NULL,
                professor VARCHAR(150) DEFAULT NULL,
                color VARCHAR(9) NOT NULL DEFAULT '#6366F1',
                UNIQUE KEY uniq_subject_name (name)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

            $pdo->exec("CREATE TABLE IF NOT EXISTS tasks (
                id INT AUTO_INCREMENT PRIMARY KEY,
                subject_id INT NOT NULL,
                name VARCHAR(200) NOT NULL,
                description TEXT NULL,
                due_date DATE,
                link VARCHAR(500) DEFAULT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                CONSTRAINT fk_task_subject FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

            $pdo->exec("CREATE TABLE IF NOT EXISTS task_completions (
                id INT AUTO_INCREMENT PRIMARY KEY,
                task_id INT NOT NULL,
                user_id INT NOT NULL,
                duration_minutes INT NOT NULL CHECK (duration_minutes >= 0),
                completed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uniq_user_task (task_id, user_id),
                CONSTRAINT fk_completion_task FOREIGN KEY (task_id) REFERENCES tasks(id) ON DELETE CASCADE,
                CONSTRAINT fk_completion_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

            $pdo->commit();
            echo page('Instalación completada', '<p>Tablas creadas correctamente. Ya puedes <a href="?action=register">registrarte</a> o <a href="?action=login">iniciar sesión</a>.</p>' . back_link());
        } catch (Throwable $e) {
            $pdo->rollBack();
            echo page('Error de instalación', '<pre>' . esc($e->getMessage()) . '</pre>' . back_link());
        }
        return;
    }

    $body = '<p>Este paso creará las tablas necesarias en la base de datos.</p>';
    $body .= '<form method="post"><button class="btn">Crear tablas</button></form>';
    $body .= back_link();
    echo page('Instalar base de datos', $body);
}

function handle_register(PDO $pdo): void {
    if (is_logged_in()) {
        header('Location: ?');
        exit;
    }
    $errors = [];
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $name = trim($_POST['name'] ?? '');
        $password = $_POST['password'] ?? '';
        $password2 = $_POST['password2'] ?? '';
        if ($name === '' || $password === '') $errors[] = 'Nombre y contraseña son obligatorios.';
        if ($password !== $password2) $errors[] = 'Las contraseñas no coinciden.';
        if (!$errors) {
            try {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare('INSERT INTO users (name, password_hash) VALUES (?, ?)');
                $stmt->execute([$name, $hash]);
                $_SESSION['user_id'] = (int)$pdo->lastInsertId();
                $_SESSION['user_name'] = $name;
                header('Location: ?');
                exit;
            } catch (PDOException $e) {
                if ($e->errorInfo[1] == 1062) {
                    $errors[] = 'Ese nombre de usuario ya existe.';
                } else {
                    $errors[] = 'Error: ' . $e->getMessage();
                }
            }
        }
    }
    $body = form_errors($errors);
    $body .= '<form method="post" class="card form"><h2>Registro</h2>
        <label>Nombre<br><input name="name" required></label>
        <label>Contraseña<br><input type="password" name="password" required></label>
        <label>Repite contraseña<br><input type="password" name="password2" required></label>
        <button class="btn">Crear cuenta</button>
        <p>¿Ya tienes cuenta? <a href="?action=login">Inicia sesión</a></p>
    </form>';
    echo page('Registro', $body);
}

function handle_login(PDO $pdo): void {
    if (is_logged_in()) {
        header('Location: ?');
        exit;
    }
    $errors = [];
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $name = trim($_POST['name'] ?? '');
        $password = $_POST['password'] ?? '';
        $stmt = $pdo->prepare('SELECT id, password_hash FROM users WHERE name = ?');
        $stmt->execute([$name]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($user && password_verify($password, $user['password_hash'])) {
            $_SESSION['user_id'] = (int)$user['id'];
            $_SESSION['user_name'] = $name;
            header('Location: ?');
            exit;
        } else {
            $errors[] = 'Credenciales incorrectas.';
        }
    }
    $body = form_errors($errors);
    $body .= '<form method="post" class="card form"><h2>Iniciar sesión</h2>
        <label>Nombre<br><input name="name" required></label>
        <label>Contraseña<br><input type="password" name="password" required></label>
        <button class="btn">Entrar</button>
        <p>¿Nuevo aquí? <a href="?action=register">Regístrate</a></p>
    </form>';
    echo page('Login', $body);
}

function handle_logout(): void {
    session_destroy();
    header('Location: ?');
    exit;
}

function handle_add_subject(PDO $pdo): void {
    $errors = [];
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $name = trim($_POST['name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $prof = trim($_POST['professor'] ?? '');
        $color = strtoupper(trim($_POST['color'] ?? '#6366F1'));
        if (!preg_match('/^#[0-9A-F]{6}$/i', $color)) $errors[] = 'Color inválido. Usa formato #RRGGBB.';
        if ($name === '') $errors[] = 'El nombre es obligatorio.';
        if (!$errors) {
            try {
                $stmt = $pdo->prepare('INSERT INTO subjects (name, email, professor, color) VALUES (?, ?, ?, ?)');
                $stmt->execute([$name, $email ?: null, $prof ?: null, $color]);
                header('Location: ?');
                exit;
            } catch (PDOException $e) {
                if ($e->errorInfo[1] == 1062) {
                    $errors[] = 'Ya existe una asignatura con ese nombre.';
                } else {
                    $errors[] = 'Error: ' . $e->getMessage();
                }
            }
        }
    }

    $body = '<h2>Nueva asignatura</h2>' . form_errors($errors) . '
    <form method="post" class="card form">
        <label>Nombre<br><input name="name" required></label>
        <label>Email<br><input type="email" name="email" placeholder="profesor@centro.es"></label>
        <label>Profesor/a<br><input name="professor"></label>
        <label>Color (#RRGGBB)<br><input name="color" value="#6366F1" pattern="#?[0-9a-fA-F]{6}"></label>
        <button class="btn">Guardar</button>
    </form>' . back_link();

    echo page('Añadir asignatura', $body);
}

function handle_add_task(PDO $pdo): void {
    $errors = [];
    $subjects = $pdo->query('SELECT id, name FROM subjects ORDER BY name')->fetchAll(PDO::FETCH_ASSOC);
    if (!$subjects) {
        echo page('Añadir tarea', '<p class="warn">Primero crea una asignatura.</p>' . link_btn('Crear asignatura', '?action=add_subject') . back_link());
        return;
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $subject_id = (int)($_POST['subject_id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $due_date = trim($_POST['due_date'] ?? '');
        $link = trim($_POST['link'] ?? '');
        if ($subject_id <= 0) $errors[] = 'Selecciona una asignatura.';
        if ($name === '') $errors[] = 'El nombre es obligatorio.';
        if ($due_date !== '' && !validate_date($due_date)) $errors[] = 'Fecha de entrega inválida (yyyy-mm-dd).';
        if (!$errors) {
            $stmt = $pdo->prepare('INSERT INTO tasks (subject_id, name, description, due_date, link) VALUES (?, ?, ?, ?, ?)');
            $stmt->execute([$subject_id, $name, $description ?: null, $due_date !== '' ? $due_date : null, $link ?: null]);
            header('Location: ?');
            exit;
        }
    }

    $opts = '';
    foreach ($subjects as $s) {
        $opts .= '<option value="' . (int)$s['id'] . '">' . esc($s['name']) . '</option>';
    }

    $body = '<h2>Nueva tarea</h2>' . form_errors($errors) . '
    <form method="post" class="card form">
        <label>Asignatura<br><select name="subject_id" required><option value="">— Selecciona —</option>' . $opts . '</select></label>
        <label>Nombre<br><input name="name" required></label>
        <label>Descripción<br><textarea name="description" rows="3"></textarea></label>
        <label>Fecha de entrega (YYYY-MM-DD)<br><input name="due_date" type="date"></label>
        <label>Enlace<br><input name="link" placeholder="https://..."></label>
        <button class="btn">Guardar</button>
    </form>' . back_link();

    echo page('Añadir tarea', $body);
}

// NEW: editar tarea (GET muestra, POST guarda)
function handle_edit_task(PDO $pdo): void {
    $errors = [];
    $id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
    if ($id <= 0) {
        echo page('Editar tarea', '<p class="warn">ID de tarea inválido.</p>' . back_link());
        return;
    }

    // cargar listas
    $subjects = $pdo->query('SELECT id, name FROM subjects ORDER BY name')->fetchAll(PDO::FETCH_ASSOC);
    if (!$subjects) {
        echo page('Editar tarea', '<p class="warn">No hay asignaturas disponibles.</p>' . back_link());
        return;
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $subject_id = (int)($_POST['subject_id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $due_date = trim($_POST['due_date'] ?? '');
        $link = trim($_POST['link'] ?? '');

        if ($subject_id <= 0) $errors[] = 'Selecciona una asignatura.';
        if ($name === '') $errors[] = 'El nombre es obligatorio.';
        if ($due_date === '' || !validate_date($due_date)) $errors[] = 'Fecha de entrega inválida (yyyy-mm-dd).';

        if (!$errors) {
            $stmt = $pdo->prepare('UPDATE tasks SET subject_id = ?, name = ?, description = ?, due_date = ?, link = ? WHERE id = ?');
            $stmt->execute([$subject_id, $name, $description ?: null, $due_date, $link ?: null, $id]);
            header('Location: ?#task-' . $id);
            exit;
        }

        // si hay errores, volvemos a pintar con los datos posteados
        $task = [
            'id' => $id,
            'subject_id' => $subject_id,
            'name' => $name,
            'description' => $description,
            'due_date' => $due_date,
            'link' => $link
        ];
    } else {
        $stmt = $pdo->prepare('SELECT id, subject_id, name, description, due_date, link FROM tasks WHERE id = ?');
        $stmt->execute([$id]);
        $task = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$task) {
            echo page('Editar tarea', '<p class="warn">La tarea no existe.</p>' . back_link());
            return;
        }
    }

    // options
    $opts = '<option value="">— Selecciona —</option>';
    foreach ($subjects as $s) {
        $sel = ((int)$task['subject_id'] === (int)$s['id']) ? ' selected' : '';
        $opts .= '<option value="' . (int)$s['id'] . '"' . $sel . '>' . esc($s['name']) . '</option>';
    }

    $body = '<h2>Editar tarea</h2>' . form_errors($errors) . '
    <form method="post" class="card form">
        <input type="hidden" name="id" value="' . (int)$task['id'] . '">
        <label>Asignatura<br><select name="subject_id" required>' . $opts . '</select></label>
        <label>Nombre<br><input name="name" value="' . esc($task['name']) . '" required></label>
        <label>Descripción<br><textarea name="description" rows="3">' . esc($task['description'] ?? '') . '</textarea></label>
        <label>Fecha de entrega (YYYY-MM-DD)<br><input name="due_date" type="date" value="' . esc($task['due_date']) . '"></label>
        <label>Enlace<br><input name="link" value="' . esc($task['link'] ?? '') . '" placeholder="https://..."></label>
        <button class="btn">Guardar cambios</button>
        <a class="btn btn-ghost" href="?#task-' . (int)$task['id'] . '">Cancelar</a>
    </form>' . back_link();

    echo page('Editar tarea', $body);
}

function handle_complete_task(PDO $pdo): void {
    $task_id = (int)($_POST['task_id'] ?? 0);
    $hours = (int)($_POST['hours'] ?? 0);
    $mins  = (int)($_POST['minutes'] ?? 0);
    $minutes = $hours * 60 + $mins;
    if ($task_id <= 0 || $minutes < 0) {
        http_response_code(400);
        echo page('Error', '<p class="warn">Datos inválidos.</p>' . back_link());
        return;
    }
    $stmt = $pdo->prepare('INSERT INTO task_completions (task_id, user_id, duration_minutes) VALUES (?, ?, ?) 
                            ON DUPLICATE KEY UPDATE duration_minutes = VALUES(duration_minutes), completed_at = CURRENT_TIMESTAMP');
    $stmt->execute([$task_id, current_user_id(), $minutes]);
    header('Location: ?#task-' . $task_id);
    exit;
}

function handle_uncomplete_task(PDO $pdo): void {
    $task_id = (int)($_POST['task_id'] ?? 0);
    if ($task_id <= 0) {
        http_response_code(400);
        echo page('Error', '<p class="warn">Datos inválidos.</p>' . back_link());
        return;
    }
    $stmt = $pdo->prepare('DELETE FROM task_completions WHERE task_id = ? AND user_id = ?');
    $stmt->execute([$task_id, current_user_id()]);
    header('Location: ?#task-' . $task_id);
    exit;
}

function render_tasks_list(PDO $pdo, int $user_id, bool $hide_completed, bool $hide_overdue, array $subject_ids): string {
    $sql = "SELECT t.id, t.name, t.description, t.due_date, t.link,
                   s.id AS subject_id, s.name AS subject_name, s.color, s.professor, s.email,
                   (SELECT AVG(NULLIF(tc.duration_minutes,0)) FROM task_completions tc WHERE tc.task_id = t.id) AS avg_minutes,
                   (SELECT COUNT(NULLIF(tc2.duration_minutes,0)) FROM task_completions tc2 WHERE tc2.task_id = t.id) AS count_completions,
                   (SELECT duration_minutes FROM task_completions tc3 WHERE tc3.task_id = t.id AND tc3.user_id = :uid) AS my_minutes
            FROM tasks t
            JOIN subjects s ON s.id = t.subject_id
            ORDER BY (t.due_date IS NULL) ASC, t.due_date ASC, t.id ASC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([':uid' => $user_id]);
    $tasks = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $today = new DateTime('today');
    $html = '';

    if (!$tasks) return '<p>No hay tareas todavía.</p>';

    $filterBySubjects = !empty($subject_ids);
    $subjectSet = $filterBySubjects ? array_flip($subject_ids) : [];

    $anyVisible = false;

    foreach ($tasks as $t) {
        $due = $t['due_date'] ? DateTime::createFromFormat('Y-m-d', $t['due_date']) : null;
        $overdue = $due ? ($due < $today) : false; // sin fecha -> no vencida
        $dstr = $due ? $due->format('d/m/Y') : 'Sin fecha';
        $mymin = $t['my_minutes'];

        // Filtros
        if ($hide_completed && $mymin !== null) continue;
        if ($hide_overdue && $overdue) continue;
        if ($filterBySubjects && !isset($subjectSet[(int)$t['subject_id']])) continue;

        $anyVisible = true;

        $dstr = $due ? $due->format('d/m/Y') : esc($t['due_date']);
        $avg  = $t['avg_minutes'] !== null ? round((float)$t['avg_minutes']) : null;
        $comps = (int)$t['count_completions'];
        $color = $t['color'] ?: '#999999';

        $meta = '<div class="meta">'
              . '<span title="Asignatura">📘 ' . esc($t['subject_name']) . '</span>'
              . '<span title="Profesor">👤 ' . esc($t['professor'] ?? '-') . '</span>'
              . '<span title="Entrega">🗓️ ' . $dstr . ($overdue ? ' <b class="overdue">(vencida)</b>' : '') . '</span>'
              . '</div>';

        $avghtml = '<span class="avg" title="Media basada en ' . $comps . ' completaciones">⏱️ ' . ($avg !== null ? ('~' . format_time_hm((int)$avg)) : '—') . '</span>';

        $link = $t['link'] ? '<a class="task-link" href="' . esc($t['link']) . '" target="_blank" rel="noopener">Enlace</a>' : '';

        $desc = $t['description'] ? '<p class="desc">' . nl2br(esc($t['description'])) . '</p>' : '';

        if (is_logged_in()) {
            if ($mymin !== null) {
                $timeBadge = ((int)$mymin > 0) ? ' (' . format_time_hm((int)$mymin) . ')' : '';
                $completeBox = '<form method="post" action="?action=uncomplete_task" class="complete-row">'
                            . '<input type="hidden" name="task_id" value="' . (int)$t['id'] . '">'
                            . '<span class="me">✅ Completada por ti' . $timeBadge . '</span>'
                            . '<button class="btn btn-ghost" title="Desmarcar">Desmarcar</button>'
                            . '</form>';
            } else {
                $completeBox = '<form method="post" action="?action=complete_task" class="complete-row">'
                            . '<input type="hidden" name="task_id" value="' . (int)$t['id'] . '">'
                            . '<label>Horas: <input name="hours" type="number" min="0" step="1" value="0" class="w80"></label>'
                            . '<label>Minutos: <input name="minutes" type="number" min="0" max="59" step="1" value="0" class="w80"></label>'
                            . '<button class="btn">Marcar completada</button>'
                            . '</form>';
            }
            $editBtn = '<a class="btn btn-ghost" href="?action=edit_task&id='.(int)$t['id'].'">Editar</a>';
        } else {
            $completeBox = '<p class="muted">Inicia sesión para marcar tu progreso.</p>';
            $editBtn = '';
        }

        $actions = '<div class="actions">' . $link . ($link && $editBtn ? ' · ' : '') . $editBtn . '</div>';

        $html .= '<article class="task card" id="task-' . (int)$t['id'] . '" style="--subject-color:' . esc($color) . '">'
               . '<div class="badge" title="Color de la asignatura" style="background:' . esc($color) . '"></div>'
               . '<header><h3>' . esc($t['name']) . '</h3>' . $avghtml . '</header>'
               . $meta . $desc . $actions . $completeBox
               . '</article>';
    }

    if (!$anyVisible) {
        $html .= '<p>No hay tareas que coincidan con los filtros.</p>';
    }

    return $html;
}

function handle_filter_tasks(PDO $pdo): void {
    $user_id = current_user_id();
    $hide_completed = isset($_GET['hide_completed']);
    $hide_overdue   = isset($_GET['hide_overdue']);
    $subject_ids = array_map('intval', $_GET['subject_ids'] ?? []);
    echo render_tasks_list($pdo, $user_id, $hide_completed, $hide_overdue, $subject_ids);
}

function handle_home(PDO $pdo): void {
    $user_id = current_user_id();

    // Lee primero GET; si no viene, usa cookies; si tampoco, usa por defecto
    $hide_completed = isset($_GET['hide_completed'])
        ? (int)($_GET['hide_completed'] ?? 0)
        : (int)($_COOKIE['task_hide_completed'] ?? 1);

    $hide_overdue = isset($_GET['hide_overdue'])
        ? 1
        : (int)($_COOKIE['task_hide_overdue'] ?? 0);

    // subject_ids puede venir en GET; si no, cookie CSV
    if (isset($_GET['subject_ids'])) {
        $selected_subject_ids = array_map('intval', $_GET['subject_ids']);
    } else {
        $cookieCsv = trim((string)($_COOKIE['task_subject_ids'] ?? ''));
        $selected_subject_ids = $cookieCsv !== '' ? array_map('intval', array_filter(explode(',', $cookieCsv))) : [];
    }

    $topbar = nav_bar('tareas');

    // Obtenemos asignaturas
    $subjects = $pdo->query('SELECT id, name, color FROM subjects ORDER BY name')->fetchAll(PDO::FETCH_ASSOC);

    // Render inicial
    $list_html = render_tasks_list($pdo, $user_id, (bool)$hide_completed, (bool)$hide_overdue, $selected_subject_ids);
    $main = '<div id="task-results">'.$list_html.'</div>';

    // Filtros en el ASIDE
    $subs_html = '';
    foreach ($subjects as $s) {
        $sid = (int)$s['id'];
        $checked = in_array($sid, $selected_subject_ids, true) ? ' checked' : '';
        $dot = '<span style="display:inline-block;width:12px;height:12px;border-radius:50%;background:'.esc($s['color']).';border:1px solid #2a3247"></span>';
        $subs_html .= '<label style="display:flex;align-items:center;gap:8px;margin:6px 0">'
                    . '<input type="checkbox" name="subject_ids[]" value="'.$sid.'"'.$checked.'>'
                    . $dot . '<span>'.esc($s['name']).'</span>'
                    . '</label>';
    }

    $filters = '
    <form id="filters-form" class="card form" style="margin-top:0">
      <div style="display:flex;flex-direction:column;gap:8px">
        <label><input type="checkbox" name="hide_completed" value="1"'.($hide_completed ? ' checked' : '').'> Ocultar completadas</label>
        <label><input type="checkbox" name="hide_overdue" value="1"'.($hide_overdue ? ' checked' : '').'> Ocultar vencidas</label>
      </div>
      <hr style="border-color:#2a3247;margin:12px 0">
      <div>
        <h3 style="margin:0 0 8px 0">Asignaturas</h3>
        <div>'.$subs_html.'</div>
      </div>
      <input type="hidden" name="action" value="home">
    </form>';

    $actions = '<div class="side-actions card">
             <h3>Acciones</h3>'
             . (is_logged_in()
                ? (link_btn('Añadir tarea', '?action=add_task'))
                : '<p class="muted">Regístrate o inicia sesión para gestionar.</p>')
             . '</div>';

    // JS asincrónico + persistencia en cookies (180 días)
    $js = <<<HTML
<script>
(function(){
  const form = document.getElementById('filters-form');
  const results = document.getElementById('task-results');
  if (!form || !results) return;

  function buildQuery(){
    const params = new URLSearchParams();
    if (form.querySelector('input[name="hide_completed"]').checked) params.set('hide_completed','1');
    if (form.querySelector('input[name="hide_overdue"]').checked)   params.set('hide_overdue','1');
    form.querySelectorAll('input[name="subject_ids[]"]:checked').forEach(cb => {
      params.append('subject_ids[]', cb.value);
    });
    return params;
  }

  function setCookie(name, value){
    // 180 días
    document.cookie = name + '=' + encodeURIComponent(value) + '; Max-Age=' + (60*60*24*180) + '; Path=/; SameSite=Lax';
  }

  async function applyFilters(){
    const qs = buildQuery();
    try {
      const resp = await fetch('?action=filter_tasks&' + qs.toString(), { headers: {'X-Requested-With':'fetch'} });
      const html = await resp.text();
      results.innerHTML = html;

      // Actualiza URL visible
      const url = new URL(window.location.href);
      url.searchParams.delete('action');
      ['hide_completed','hide_overdue'].forEach(k => url.searchParams.delete(k));
      url.searchParams.delete('subject_ids[]');
      if (qs.has('hide_completed')) url.searchParams.set('hide_completed','1');
      if (qs.has('hide_overdue'))   url.searchParams.set('hide_overdue','1');
      qs.getAll('subject_ids[]').forEach(v => url.searchParams.append('subject_ids[]', v));
      history.replaceState(null, '', url);

      // Guarda cookies
      const hideCompleted = qs.has('hide_completed') ? '1' : '0';
      const hideOverdue   = qs.has('hide_overdue')   ? '1' : '0';
      const subs = qs.getAll('subject_ids[]').join(',');
      setCookie('task_hide_completed', hideCompleted);
      setCookie('task_hide_overdue', hideOverdue);
      setCookie('task_subject_ids', subs);
    } catch(e){
      console.error(e);
    }
  }

  form.addEventListener('change', (e) => {
    if (e.target.matches('input[type="checkbox"]')) applyFilters();
  });
})();
</script>
HTML;

    $body = '<div class="grid">'
          . '<div>' . $topbar . $main . '</div>'
          . '<aside>' . $actions . $filters . '</aside>'
          . '</div>' . $js;

    echo page('Tareas Clase', $body);
}

//----------------------------------------------------
// HELPERS
//----------------------------------------------------
function db_connect($host, $db, $user, $pass): PDO {
    try {
        $dsn = "mysql:host=$host;dbname=$db;charset=utf8mb4";
        $pdo = new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        return $pdo;
    } catch (PDOException $e) {
        $msg = '<p class="warn">No se pudo conectar a la base de datos.</p><pre>' . esc($e->getMessage()) . '</pre>';
        echo page('Error de conexión', $msg);
        exit;
    }
}

function format_time_hm(int $minutes): string {
    if ($minutes <= 0) return '0 min';
    $h = intdiv($minutes, 60);
    $m = $minutes % 60;
    if ($h > 0 && $m > 0) return "{$h} h {$m} min";
    if ($h > 0) return "{$h} h";
    return "{$m} min";
}

function env_check(): void {
    if (version_compare(PHP_VERSION, '8.0.0', '<')) {
        echo page('PHP muy antiguo', '<p class="warn">Se requiere PHP 8.0 o superior.</p>');
        exit;
    }
}

function is_logged_in(): bool { return isset($_SESSION['user_id']); }
function require_login(): void { if (!is_logged_in()) { header('Location: ?action=login'); exit; } }
function current_user_id(): int { return (int)($_SESSION['user_id'] ?? 0); }
function current_user_name(): string { return (string)($_SESSION['user_name'] ?? ''); }

function esc($s): string { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function validate_date($s): bool { $d = DateTime::createFromFormat('Y-m-d', $s); return $d && $d->format('Y-m-d') === $s; }

function nav_bar(string $active = 'tareas'): string {
    // $active puede ser 'tareas' o 'horario'

    $auth = is_logged_in()
        ? '<div class="auth">👋 ' . esc(current_user_name()) . ' · <a href="?action=logout" class="btn btn-ghost">Salir</a></div>'
        : '<div class="auth"><a href="?action=login" class="btn btn-ghost">Entrar</a> <a href="?action=register" class="btn">Registro</a></div>';

    // clases dinámicas para marcar la pestaña activa
    $tareasClass  = 'nav-link' . ($active === 'tareas'  ? ' active' : '');
    $horarioClass = 'nav-link' . ($active === 'horario' ? ' active' : '');

    // Nota: "?" apunta a la lista de tareas (tasks_app.php)
    //       "horario.php" apunta al horario
    return '
    <div class="topbar card">
        <div class="topbar-left">
            <div class="app-title">📚 Lista de tareas</div>
            <nav class="nav-main">
                <a class="'.$tareasClass.'" href="?">Tareas</a>
                <a class="'.$horarioClass.'" href="horario.php">Horario</a>
            </nav>
        </div>
        '.$auth.'
    </div>';
}

function page(string $title, string $body): string {
    $css = styles();
    return "<!doctype html><html lang=es><head><meta charset=utf-8><meta name=viewport content='width=device-width,initial-scale=1'>
    <title>" . esc($title) . "</title>
    <style>$css</style>
    </head><body>
    <main class='container'>
      $body
    </main>
    </body></html>";
}

function back_link(): string { return '<p><a href="?" class="btn btn-ghost">← Volver</a></p>'; }
function link_btn($label, $href): string { return '<p><a class="btn" href="' . esc($href) . '">' . esc($label) . '</a></p>'; }

function form_errors(array $errors): string {
    if (!$errors) return '';
    $html = '<div class="errors card">';
    foreach ($errors as $e) $html .= '<p>⚠️ ' . esc($e) . '</p>';
    $html .= '</div>';
    return $html;
}

function styles(): string { return <<<CSS
:root { --bg:#0b0e14; --card:#121826; --muted:#9aa4b2; --text:#e5e7eb; --accent:#4f46e5; --over:#ef4444; }

*{box-sizing:border-box}
body{
    margin:0;
    font-family:system-ui,-apple-system,Segoe UI,Roboto,Inter,Ubuntu,Arial,sans-serif;
    background:var(--bg);
    color:var(--text)
}
.container{
    max-width:1100px;
    margin:0 auto;
    padding:16px
}

/* TOPBAR / NAV */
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

/* pestañas navegación */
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
    gap:12px
}

/* CARDS / BOTONES / FORM / LAYOUT */
.card{
    background:var(--card);
    border:1px solid #23293a;
    border-radius:16px;
    padding:16px;
    box-shadow:0 8px 24px rgba(0,0,0,.25);
    margin:12px 0
}
.btn{
    display:inline-block;
    background:var(--accent);
    color:#fff;
    padding:10px 14px;
    border-radius:10px;
    text-decoration:none;
    border:none;
    cursor:pointer
}
.btn:hover{opacity:.9}
.btn-ghost{
    background:transparent;
    border:1px solid #2a3247;
    color:#d1d5db;
    padding:8px 12px;
    border-radius:10px;
    cursor:pointer;
    text-decoration:none
}
.form label{display:block;margin:8px 0}
.form input,.form select,.form textarea{
    width:100%;
    padding:10px;
    border-radius:10px;
    border:1px solid #2a3247;
    background:#0e1422;
    color:#fff
}
.errors{
    border:1px solid #4b5563
}

/* GRID GENERAL DE LA PÁGINA PRINCIPAL */
.grid{
    display:grid;
    grid-template-columns:1fr;
    gap:16px
}
@media(min-width:900px){
    .grid{
        grid-template-columns:3fr 1fr
    }
}

/* BLOQUES DE INFO DE TAREAS */
.meta{
    display:flex;
    flex-wrap:wrap;
    gap:10px;
    margin:8px 0;
    color:var(--muted)
}
.meta span{
    display:inline-flex;
    align-items:center;
    gap:6px
}
.task{
    position:relative;
    padding-left:14px;
    border-left:4px solid var(--subject-color,#888)
}
.task .badge{
    position:absolute;
    left:-2px;
    top:12px;
    width:8px;
    height:24px;
    border-radius:4px
}
.task header{
    display:flex;
    justify-content:space-between;
    align-items:center;
    gap:12px
}
.task h3{margin:0}
.task .avg{
    color:#a5b4fc;
    font-weight:600
}
.task .desc{
    margin:10px 0;
    color:#dbeafe
}
.task .actions{
    margin-top:6px
}
.task .task-link{
    border-bottom:1px dotted #a5b4fc;
    color:#a5b4fc
}
.overdue{
    color:var(--over)
}
.complete-row{
    display:flex;
    align-items:center;
    gap:10px;
    margin-top:12px
}
.w80{max-width:110px}

.muted{color:var(--muted)}
.center{text-align:center}
.side-actions h3{margin-top:0}
CSS; }


// ----------------------------------------------------
// End of file
// ----------------------------------------------------
?>
