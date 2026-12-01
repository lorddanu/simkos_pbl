<?php
require_once __DIR__ . '/../database/database.php';

function kirim_email_otp(string $emailTujuan, string $kode): bool
{
    $autoload = dirname(__DIR__) . '/vendor/autoload.php';
    if (!is_file($autoload)) {
        error_log('PHPMailer belum terpasang. Jalankan composer install.');
        return false;
    }
    require_once $autoload;

    $smtpUser = getenv('MAIL_USERNAME') ?: '';
    $smtpPass = getenv('MAIL_PASSWORD') ?: '';
    $fromName = getenv('MAIL_FROM_NAME') ?: 'SIMKOS Bu Yuli';
    if ($smtpUser === '' || $smtpPass === '') {
        error_log('Konfigurasi MAIL_USERNAME atau MAIL_PASSWORD belum diisi pada .env.');
        return false;
    }

    $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host = getenv('MAIL_HOST') ?: 'smtp.gmail.com';
        $mail->SMTPAuth = true;
        $mail->Username = $smtpUser;
        $mail->Password = $smtpPass;
        $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port = (int) (getenv('MAIL_PORT') ?: 587);
        $mail->CharSet = 'UTF-8';
        $mail->setFrom($smtpUser, $fromName);
        $mail->addAddress($emailTujuan);
        $mail->isHTML(true);
        $mail->Subject = 'Kode OTP Pemulihan Kata Sandi SIMKOS';
        $safeCode = htmlspecialchars($kode, ENT_QUOTES, 'UTF-8');
        $mail->Body = '<div style="font-family:Arial,sans-serif;max-width:520px;margin:auto;padding:24px;color:#263238">'
            . '<h2 style="color:#2457a7">Pemulihan Kata Sandi SIMKOS</h2>'
            . '<p>Gunakan kode berikut untuk melanjutkan pemulihan kata sandi akun Anda:</p>'
            . '<div style="font-size:32px;font-weight:bold;letter-spacing:8px;padding:16px 0;color:#2457a7">' . $safeCode . '</div>'
            . '<p>Kode berlaku selama <strong>10 menit</strong>. Jangan bagikan kode ini kepada siapa pun.</p>'
            . '<p>Jika Anda tidak meminta pemulihan kata sandi, abaikan email ini.</p></div>';
        $mail->AltBody = "Kode OTP SIMKOS Anda: {$kode}. Kode berlaku selama 10 menit. Jangan bagikan kode ini.";
        $mail->send();
        return true;
    } catch (\Throwable $e) {
        error_log('Gagal mengirim email OTP: ' . $e->getMessage());
        return false;
    }
}
