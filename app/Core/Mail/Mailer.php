<?php
declare(strict_types=1);

namespace ExamCore\Core\Mail;

use PHPMailer\PHPMailer\Exception as MailerException;
use PHPMailer\PHPMailer\PHPMailer;
use RuntimeException;

final class Mailer
{
    /** @param array<string, mixed> $config see config/mail.php */
    public function __construct(private readonly array $config)
    {
    }

    public function enabled(): bool
    {
        return (bool) ($this->config['enabled'] ?? false);
    }

    /**
     * Send one HTML email with a plain-text alternative.
     *
     * @throws RuntimeException when sending fails, so the queue can retry.
     */
    public function send(string $toAddress, string $toName, string $subject, string $html, string $text): void
    {
        if (!$this->enabled()) {
            return;
        }
        if (filter_var($toAddress, FILTER_VALIDATE_EMAIL) === false) {
            throw new RuntimeException('Recipient address is invalid.');
        }

        if (($this->config['transport'] ?? 'mail') === 'brevo') {
            $this->sendViaBrevo($toAddress, $toName, $subject, $html, $text);
            return;
        }

        $mail = new PHPMailer(true);
        try {
            $mail->CharSet = PHPMailer::CHARSET_UTF8;
            $mail->Timeout = max(5, (int) ($this->config['timeout'] ?? 15));
            if (($this->config['transport'] ?? 'mail') === 'smtp') {
                $mail->isSMTP();
                $mail->Host = (string) $this->config['host'];
                $mail->Port = (int) $this->config['port'];
                $username = (string) ($this->config['username'] ?? '');
                $mail->SMTPAuth = $username !== '';
                $mail->Username = $username;
                $mail->Password = (string) ($this->config['password'] ?? '');
                $encryption = (string) ($this->config['encryption'] ?? 'tls');
                $mail->SMTPSecure = match ($encryption) {
                    'ssl' => PHPMailer::ENCRYPTION_SMTPS,
                    'tls' => PHPMailer::ENCRYPTION_STARTTLS,
                    default => '',
                };
                $mail->SMTPAutoTLS = $encryption !== '';
            } else {
                $mail->isMail();
            }
            $mail->setFrom((string) $this->config['from_address'], (string) $this->config['from_name']);
            $mail->addAddress($toAddress, $toName);
            $mail->Subject = $subject;
            $mail->isHTML(true);
            $mail->Body = $html;
            $mail->AltBody = $text;
            $mail->send();
        } catch (MailerException $exception) {
            // ErrorInfo never contains the SMTP password.
            throw new RuntimeException('Email could not be sent: ' . $mail->ErrorInfo, 0, $exception);
        }
    }

    /**
     * Send through Brevo's HTTPS API. Used on hosts that block SMTP ports
     * (e.g. InfinityFree) but allow outgoing HTTPS.
     */
    private function sendViaBrevo(string $toAddress, string $toName, string $subject, string $html, string $text): void
    {
        $apiKey = (string) ($this->config['api_key'] ?? '');
        if ($apiKey === '') {
            throw new RuntimeException('Email could not be sent: Brevo API key is missing.');
        }
        $to = ['email' => $toAddress];
        if ($toName !== '') {
            $to['name'] = $toName;
        }
        $payload = json_encode([
            'sender' => ['email' => (string) $this->config['from_address'], 'name' => (string) $this->config['from_name']],
            'to' => [$to],
            'subject' => $subject,
            'htmlContent' => $html,
            'textContent' => $text,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

        $ch = curl_init('https://api.brevo.com/v3/smtp/email');
        if ($ch === false) {
            throw new RuntimeException('Email could not be sent: cURL is unavailable.');
        }
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => max(5, (int) ($this->config['timeout'] ?? 15)),
            CURLOPT_HTTPHEADER => [
                'accept: application/json',
                'content-type: application/json',
                'api-key: ' . $apiKey,
            ],
        ]);
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($body === false) {
            throw new RuntimeException('Email could not be sent: ' . $error);
        }
        if ($status < 200 || $status >= 300) {
            // Brevo's error body never echoes the API key.
            throw new RuntimeException('Email could not be sent: Brevo returned ' . $status . ' ' . substr((string) $body, 0, 300));
        }
    }
}
