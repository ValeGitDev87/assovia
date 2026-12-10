<?php
declare(strict_types=1);

namespace Assovia\Mail;

use Assovia\Core\Env;
use Assovia\Core\Logger;
use PHPMailer\PHPMailer\Exception as MailException;
use PHPMailer\PHPMailer\PHPMailer;

/**
 * Invio delle email. Con MAIL_DRIVER=log (sviluppo) le email non partono:
 * vengono scritte in storage/logs/mail-AAAA-MM-GG.log, link compresi.
 */
final class Mailer
{
    /** Restituisce true se l'email è partita (o è stata scritta nel log in sviluppo). */
    public static function send(string $to, string $toName, string $subject, string $text, string $fromName = ''): bool
    {
        $fromName = $fromName !== '' ? $fromName : Env::get('SMTP_FROM_NAME', 'ASSOVIA');

        if (strtolower(Env::get('MAIL_DRIVER', 'log')) !== 'smtp') {
            $entry = sprintf("==== %s\nA: %s <%s>\nDa: %s\nOggetto: %s\n\n%s\n\n", gmdate('c'), $toName, $to, $fromName, $subject, $text);
            @file_put_contents(ASSOVIA_ROOT . '/storage/logs/mail-' . date('Y-m-d') . '.log', $entry, FILE_APPEND | LOCK_EX);
            Logger::info('Email scritta nel log (MAIL_DRIVER=log)', ['to' => $to, 'subject' => $subject]);
            return true;
        }

        $mail = new PHPMailer(true);
        try {
            $mail->isSMTP();
            $mail->Host = Env::required('SMTP_HOST');
            $mail->Port = Env::int('SMTP_PORT', 465);
            $mail->SMTPAuth = true;
            $mail->Username = Env::get('SMTP_USERNAME');
            $mail->Password = Env::get('SMTP_PASSWORD');
            $mail->SMTPSecure = strtolower(Env::get('SMTP_SECURITY', 'ssl')) === 'tls'
                ? PHPMailer::ENCRYPTION_STARTTLS
                : PHPMailer::ENCRYPTION_SMTPS;
            $mail->Timeout = 15;
            $mail->CharSet = PHPMailer::CHARSET_UTF8;
            $mail->setFrom(Env::required('SMTP_FROM_EMAIL'), $fromName);
            $mail->addAddress($to, $toName);
            $mail->Subject = $subject;
            $mail->Body = $text;
            $mail->isHTML(false);
            $mail->send();
            Logger::info('Email inviata', ['to' => $to, 'subject' => $subject]);
            return true;
        } catch (MailException $error) {
            Logger::error('Invio email non riuscito', ['to' => $to, 'subject' => $subject, 'message' => $mail->ErrorInfo]);
            return false;
        }
    }
}
