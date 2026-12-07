<?php
declare(strict_types=1);

/**
 * NORDHAVEN - includes/mailer.php
 *
 *   send_mail($to, $subject, $plainTextBody): bool
 *   absolute_url('reset_password.php?token=...'): string
 *
 * Drivers (set MAIL_DRIVER in config/mail.php):
 *   'log'  writes the message to storage/mail.log (no mail server needed)
 *   'smtp' sends with PHPMailer. Install it either way:
 *            a) Composer:  cd C:\xampp\htdocs\nordhaven  &&  composer require phpmailer/phpmailer
 *            b) Manually:  download PHPMailer, copy its "src" folder to  lib/PHPMailer/src/
 */

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception as PHPMailerException;

require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/../config/db.php';      // APP_DEBUG
require_once __DIR__ . '/../config/mail.php';

/** Full URL for a site path, built from APP_URL (never from request headers). */
function absolute_url(string $path): string
{
    return rtrim(APP_URL, '/') . url($path);
}

/** Dev driver: append the message to storage/mail.log (blocked from the web by storage/.htaccess). */
function mail_write_log(string $to, string $subject, string $body): bool
{
    $dir = __DIR__ . '/../storage';
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
        error_log('[NORDHAVEN] cannot create storage/ for mail.log');
        return false;
    }

    $entry = '=== ' . gmdate('Y-m-d H:i:s') . " UTC ===\n"
           . 'To: ' . $to . "\n"
           . 'Subject: ' . $subject . "\n\n"
           . $body . "\n\n";

    return file_put_contents($dir . '/mail.log', $entry, FILE_APPEND | LOCK_EX) !== false;
}

/** Load PHPMailer from Composer or from lib/PHPMailer/src. */
function mail_load_phpmailer(): bool
{
    if (class_exists(PHPMailer::class, false)) {
        return true;
    }

    $autoload = __DIR__ . '/../vendor/autoload.php';
    if (is_file($autoload)) {
        require_once $autoload;
        return class_exists(PHPMailer::class);
    }

    $src = __DIR__ . '/../lib/PHPMailer/src/';
    if (is_file($src . 'PHPMailer.php')) {
        require_once $src . 'Exception.php';
        require_once $src . 'PHPMailer.php';
        require_once $src . 'SMTP.php';
        return true;
    }

    return false;
}

/** Send a plain-text email. Returns true on success; failures are logged, never thrown. */
function send_mail(string $to, string $subject, string $body): bool
{
    if (MAIL_DRIVER === 'smtp') {
        if (!mail_load_phpmailer()) {
            error_log('[NORDHAVEN] MAIL_DRIVER is smtp but PHPMailer was not found (vendor/ or lib/PHPMailer/src/).');
            return false;
        }

        try {
            $mail = new PHPMailer(true);
            $mail->isSMTP();
            $mail->Host       = SMTP_HOST;
            $mail->Port       = SMTP_PORT;
            $mail->SMTPAuth   = SMTP_USER !== '';
            $mail->Username   = SMTP_USER;
            $mail->Password   = SMTP_PASS;
            $mail->SMTPSecure = SMTP_SECURE === 'ssl' ? PHPMailer::ENCRYPTION_SMTPS : PHPMailer::ENCRYPTION_STARTTLS;
            $mail->CharSet    = 'UTF-8';

            $mail->setFrom(MAIL_FROM_ADDRESS, MAIL_FROM_NAME);
            $mail->addAddress($to);
            $mail->isHTML(false);
            $mail->Subject = $subject;
            $mail->Body    = $body;
            $mail->send();
            return true;
        } catch (PHPMailerException $e) {
            error_log('[NORDHAVEN] mail send failed: ' . $e->getMessage());
            return false;
        }
    }

    return mail_write_log($to, $subject, $body);
}
