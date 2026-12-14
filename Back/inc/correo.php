<?php

require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;

function url_aplicacion(string $ruta): string
{
    $base = rtrim((string)getenv('APP_URL'), '/');
    $partes = $base === '' ? false : parse_url($base);
    if (
        !$partes
        || !isset($partes['scheme'], $partes['host'])
        || !in_array($partes['scheme'], ['http', 'https'], true)
        || (strtolower((string)(getenv('APP_ENV') ?: 'development')) === 'production' && $partes['scheme'] !== 'https')
    ) {
        throw new RuntimeException('APP_URL debe ser una URL absoluta y usar HTTPS en producción.');
    }

    return $base . '/' . ltrim($ruta, '/');
}

function enviar_correo_cliente(string $destinatario, string $asunto, string $mensaje, string $enlace): void
{
    $host = trim((string)getenv('SMTP_HOST'));
    $usuario = trim((string)getenv('SMTP_USER'));
    $contrasena = (string)getenv('SMTP_PASS');
    $puerto = filter_var(getenv('SMTP_PORT'), FILTER_VALIDATE_INT);
    $cifrado = strtolower(trim((string)getenv('SMTP_ENCRYPTION')));
    $remitente = trim((string)getenv('MAIL_FROM'));
    $nombreRemitente = trim((string)getenv('MAIL_FROM_NAME'));

    if (
        $host === ''
        || $usuario === ''
        || $contrasena === ''
        || !$puerto
        || $puerto < 1
        || $puerto > 65535
        || !in_array($cifrado, ['tls', 'ssl'], true)
        || !filter_var($remitente, FILTER_VALIDATE_EMAIL)
        || !filter_var($destinatario, FILTER_VALIDATE_EMAIL)
        || $nombreRemitente === ''
    ) {
        throw new RuntimeException('La configuración SMTP no está completa o no es válida.');
    }

    $mail = new PHPMailer(true);
    $mail->isSMTP();
    $mail->Host = $host;
    $mail->Port = $puerto;
    $mail->SMTPAuth = true;
    $mail->Username = $usuario;
    $mail->Password = $contrasena;
    $mail->SMTPSecure = $cifrado === 'ssl'
        ? PHPMailer::ENCRYPTION_SMTPS
        : PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Timeout = 10;
    $mail->Timelimit = 15;
    $mail->CharSet = PHPMailer::CHARSET_UTF8;
    $mail->setFrom($remitente, $nombreRemitente);
    $mail->addAddress($destinatario);
    $mail->isHTML(true);
    $mail->Subject = $asunto;
    $mail->Body = '<p>' . nl2br(htmlspecialchars($mensaje, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')) . '</p>'
        . '<p><a href="' . htmlspecialchars($enlace, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '">Continuar</a></p>';
    $mail->AltBody = $mensaje . "\n\n" . $enlace;
    $mail->send();
}
