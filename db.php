<?php
// db.php — configuración de base de datos (rellena con tus credenciales)
$DB_HOST   = 'localhost';
$DB_NAME   = 'tareas';
$DB_USER   = 'tareas';
$DB_PASS   = 'Taller123.';
$DB_CHARSET= 'utf8mb4';

$dsn = "mysql:host={$DB_HOST};dbname={$DB_NAME};charset={$DB_CHARSET}";
$options = [
  PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
  PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
  PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
  $pdo = new PDO($dsn, $DB_USER, $DB_PASS, $options);
} catch (Throwable $e) {
  http_response_code(500);
  echo "Error de conexión a la base de datos.";
  // En producción, no muestres detalles del error:
  // echo $e->getMessage();
  exit;
}
