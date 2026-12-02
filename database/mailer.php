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
        $emailCssPath = __DIR__ . '/../assets/css/email.css';
        $emailCss = is_file($emailCssPath) ? file_get_contents($emailCssPath) : '';
        $mail->Body = ($emailCss !== '' ? '<style>' . $emailCss . '</style>' : '')
            . '<div class="email-otp-wrap">'
            . '<h2 class="email-otp-title">Pemulihan Kata Sandi SIMKOS</h2>'
            . '<p>Gunakan kode berikut untuk melanjutkan pemulihan kata sandi akun Anda:</p>'
            . '<div class="email-otp-code">' . $safeCode . '</div>'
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
