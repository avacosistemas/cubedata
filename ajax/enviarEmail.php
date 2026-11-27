<?php
declare(strict_types=1);

use PHPMailer\PHPMailer\PHPMailer;

header('Content-Type: application/json; charset=utf-8');

function respond(int $status, array $payload): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    respond(405, ['ok' => false, 'message' => 'Método no permitido.']);
}

$fields = ['nombre' => 120, 'empresa' => 160, 'email' => 254, 'telefono' => 30, 'mensaje' => 5000];
$data = [];
foreach ($fields as $field => $maxLength) {
    $value = $_POST[$field] ?? null;
    if (!is_string($value)) {
        respond(400, ['ok' => false, 'message' => 'Completá todos los campos requeridos.']);
    }
    $value = trim($value);
    $characterCount = preg_match_all('/./us', $value);
    if (($field !== 'mensaje' && $value === '') || $characterCount === false || $characterCount > $maxLength) {
        respond(400, ['ok' => false, 'message' => 'Revisá los datos ingresados.']);
    }
    $data[$field] = $value;
}

if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL) || !preg_match('/^[0-9+() .-]{6,30}$/', $data['telefono'])) {
    respond(400, ['ok' => false, 'message' => 'El email o el teléfono no son válidos.']);
}

$autoload = __DIR__ . '/../vendor/autoload.php';
if (!is_file($autoload)) {
    error_log('CubeData contact form: falta vendor/autoload.php; ejecutar composer install.');
    respond(500, ['ok' => false, 'message' => 'No se pudo enviar el mensaje.']);
}
require $autoload;

Dotenv\Dotenv::createImmutable(dirname(__DIR__))->safeLoad();

$config = static function (string $key, string $default = ''): string {
    $value = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);
    return $value === false || $value === null ? $default : (string) $value;
};

$host = $config('CUBEDATA_SMTP_HOST');
$username = $config('CUBEDATA_SMTP_USERNAME');
$password = $config('CUBEDATA_SMTP_PASSWORD');
$from = $config('CUBEDATA_MAIL_FROM', $username);
$recipient = $config('CUBEDATA_MAIL_TO', 'juan@cubedata.io');
$secure = strtolower($config('CUBEDATA_SMTP_SECURE', 'tls'));

if ($host === '' || $username === '' || $password === '' || !filter_var($from, FILTER_VALIDATE_EMAIL) || !filter_var($recipient, FILTER_VALIDATE_EMAIL) || !in_array($secure, ['tls', 'ssl'], true)) {
    error_log('CubeData contact form: configuración SMTP incompleta o inválida.');
    respond(500, ['ok' => false, 'message' => 'El formulario no está disponible temporalmente.']);
}

$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$body = '<table style="font-size:1rem;margin:0 auto;font-family:Arial;border-radius:10px;background-color:#f3f3ff;border:30px solid #f3f3ff;text-align:center">'
    . '<tr><td><img src="https://cubedata.io/assets/img/logo-cube.png" alt="CubeData" style="width:300px;max-width:100%;display:block;margin:0 auto"></td></tr>'
    . '<tr><td style="text-align:left">'
    . '<b>Nombre</b>: ' . nl2br($escape($data['nombre'])) . '<br>'
    . '<b>Empresa</b>: ' . nl2br($escape($data['empresa'])) . '<br>'
    . '<b>Email</b>: ' . $escape($data['email']) . '<br>'
    . '<b>Teléfono</b>: ' . $escape($data['telefono']) . '<br>'
    . '<b>Comentarios</b>:<br>' . nl2br($escape($data['mensaje']))
    . '</td></tr></table>';

try {
    $mail = new PHPMailer(true);
    $mail->isSMTP();
    $mail->Host = $host;
    $mail->SMTPAuth = true;
    $mail->Username = $username;
    $mail->Password = $password;
    $mail->SMTPSecure = $secure === 'ssl' ? PHPMailer::ENCRYPTION_SMTPS : PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port = (int) $config('CUBEDATA_SMTP_PORT', $secure === 'ssl' ? '465' : '587');
    $mail->CharSet = PHPMailer::CHARSET_UTF8;
    $mail->setFrom($from, 'Info Web CubeData');
    $mail->addAddress($recipient, 'CubeData');
    $mail->addReplyTo($data['email'], $data['nombre']);
    $mail->isHTML(true);
    $mail->Subject = 'Consulta vía sitio web CubeData';
    $mail->Body = $body;
    $mail->AltBody = "Nombre: {$data['nombre']}\nEmpresa: {$data['empresa']}\nEmail: {$data['email']}\nTeléfono: {$data['telefono']}\nComentarios: {$data['mensaje']}";
    $mail->send();
    respond(200, ['ok' => true, 'message' => 'Mensaje enviado.']);
} catch (Throwable $exception) {
    error_log('CubeData contact form: fallo al enviar correo: ' . $exception->getMessage());
    respond(502, ['ok' => false, 'message' => 'No se pudo enviar el mensaje.']);
}
