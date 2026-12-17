<?php
declare(strict_types=1);
use PHPMailer\PHPMailer\PHPMailer;
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
function respond(int $status, array $body): never {
    http_response_code($status); echo json_encode($body, JSON_UNESCAPED_SLASHES); exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Allow: POST'); respond(405, ['success'=>false,'message'=>'Method not allowed.']); }
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($origin !== '') {
    $host = preg_replace('/:\\d+$/', '', $_SERVER['HTTP_HOST'] ?? '');
    $originHost = parse_url($origin, PHP_URL_HOST);
    if (!$originHost || strcasecmp($originHost, $host) !== 0) respond(403, ['success'=>false,'message'=>'Request origin not allowed.']);
}
if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') === false) respond(415, ['success'=>false,'message'=>'Unsupported request format.']);
$data = json_decode(file_get_contents('php://input') ?: '', true);
if (!is_array($data)) respond(400, ['success'=>false,'message'=>'Invalid form submission.']);
if (!empty($data['website'])) respond(200, ['success'=>true,'message'=>'Message received.']);
$name = trim((string)($data['from_name'] ?? ''));
$email = trim((string)($data['reply_to'] ?? ''));
$message = trim((string)($data['message'] ?? ''));
if ($name === '' || mb_strlen($name) > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 254 || $message === '' || mb_strlen($message) > 5000) {
    respond(422, ['success'=>false,'message'=>'Please enter a valid name, email and message (maximum 5000 characters).']);
}
session_start(); $now = time();
if (isset($_SESSION['last_contact_sent']) && ($now - (int)$_SESSION['last_contact_sent']) < 20) respond(429, ['success'=>false,'message'=>'Please wait a few seconds before sending another message.']);
$configPath = __DIR__ . '/config.php'; $autoloadPath = __DIR__ . '/vendor/autoload.php';
if (!is_file($configPath) || !is_file($autoloadPath)) respond(503, ['success'=>false,'message'=>'The contact service is not configured yet. Please email chinmayrajurs@gmail.com directly.']);
$config = require $configPath; require $autoloadPath;
try {
    $mail = new PHPMailer(true); $mail->isSMTP(); $mail->Host = (string)$config['smtp_host']; $mail->SMTPAuth = true;
    $mail->Username = (string)$config['smtp_username']; $mail->Password = (string)$config['smtp_password'];
    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS; $mail->Port = (int)$config['smtp_port']; $mail->CharSet = 'UTF-8';
    $mail->setFrom((string)$config['smtp_username'], 'Portfolio Contact Form');
    $mail->addAddress((string)$config['to_email'], (string)$config['to_name']); $mail->addReplyTo($email, $name);
    $mail->Subject = 'New portfolio message from ' . $name; $mail->isHTML(false);
    $mail->Body = "New message received from your portfolio website.\n\nName: {$name}\nEmail: {$email}\n\nMessage:\n{$message}\n";
    $mail->send(); $_SESSION['last_contact_sent'] = $now;
    respond(200, ['success'=>true,'message'=>'Message sent successfully.']);
} catch (Throwable $error) {
    error_log('Portfolio contact form error: ' . $error->getMessage());
    respond(500, ['success'=>false,'message'=>'We could not send your message right now. Please try again later or email directly.']);
}
