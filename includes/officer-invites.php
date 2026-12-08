<?php
declare(strict_types=1);

use PHPMailer\PHPMailer\PHPMailer;

// ---------------------------------------------------------------------------
// SMTP config helper
// ---------------------------------------------------------------------------

/**
 * Read and validate SMTP settings from the config globals.
 * Returns an array of validated config values.
 * Throws DomainException when required values are missing or invalid.
 *
 * @return array{publicUrl:string, host:string, port:int, username:string, password:string, fromAddress:string, fromName:string, encryption:string}
 */
function build_smtp_config(): array {
  global $APP_PUBLIC_URL, $SMTP_HOST, $SMTP_PORT, $SMTP_ENCRYPTION,
         $SMTP_USERNAME, $SMTP_PASSWORD, $SMTP_FROM_ADDRESS, $SMTP_FROM_NAME;

  $publicUrl = rtrim((string)($APP_PUBLIC_URL ?? ''), '/');
  $host = (string)($SMTP_HOST ?? '');
  $from = (string)($SMTP_FROM_ADDRESS ?? '');
  $port = filter_var($SMTP_PORT ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);

  if (!filter_var($publicUrl, FILTER_VALIDATE_URL) || !in_array((string)parse_url($publicUrl, PHP_URL_SCHEME), ['https'], true)
      || $host === '' || $from === '' || !$port) {
    throw new DomainException('Officer setup email is not configured. Set HTTPS APP_PUBLIC_URL and SMTP settings in the private config file first.');
  }

  $encryption = strtolower((string)($SMTP_ENCRYPTION ?? 'tls'));
  if ($encryption !== 'tls' && $encryption !== 'ssl' && $encryption !== '') {
    throw new DomainException('SMTP_ENCRYPTION must be tls, ssl, or blank.');
  }

  return [
    'publicUrl'   => $publicUrl,
    'host'        => $host,
    'port'        => (int)$port,
    'username'    => (string)($SMTP_USERNAME ?? ''),
    'password'    => (string)($SMTP_PASSWORD ?? ''),
    'fromAddress' => $from,
    'fromName'    => (string)($SMTP_FROM_NAME ?? 'PUP Hygears'),
    'encryption'  => $encryption,
  ];
}

// ---------------------------------------------------------------------------
// Public functions
// ---------------------------------------------------------------------------

/** Send an invitation using SMTP settings loaded from the external app config. */
function send_officer_invite(string $recipient, string $name, string $rawToken): void {
  $cfg = build_smtp_config();

  $autoload = dirname(__DIR__) . '/vendor/autoload.php';
  if (!is_file($autoload)) throw new RuntimeException('Email support is not installed. Run Composer install before sending invitations.');
  require_once $autoload;
  if (!class_exists(PHPMailer::class)) throw new RuntimeException('PHPMailer is missing. Run Composer install to restore email support.');

  $link = $cfg['publicUrl'] . '/officer-invite.php?token=' . rawurlencode($rawToken);
  $mail = new PHPMailer(true);
  $mail->isSMTP();
  $mail->Host = $cfg['host'];
  $mail->Port = $cfg['port'];
  $mail->SMTPAuth = $cfg['username'] !== '';
  if ($mail->SMTPAuth) {
    $mail->Username = $cfg['username'];
    $mail->Password = $cfg['password'];
  }
  if ($cfg['encryption'] === 'tls') $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
  elseif ($cfg['encryption'] === 'ssl') $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
  $mail->CharSet = 'UTF-8';
  $mail->setFrom($cfg['fromAddress'], $cfg['fromName']);
  $mail->addAddress($recipient, $name);
  $mail->Subject = 'Set up your PUP Hygears officer login';
  $mail->isHTML(true);
  $safeName = htmlspecialchars($name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
  $safeLink = htmlspecialchars($link, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
  $mail->Body = '<p>Hello ' . $safeName . ',</p><p>An approving role was assigned to your Hygears member account. Use this one-time link within 24 hours to set your officer login password:</p><p><a href="' . $safeLink . '">Set up officer login</a></p><p>If you did not expect this, contact a club officer.</p>';
  $mail->AltBody = "Hello {$name},\n\nSet up your Hygears officer login within 24 hours: {$link}\n\nIf you did not expect this, contact a club officer.";
  $mail->send();
}

/** Create a fresh, single-use invitation and email its raw token. */
function issue_officer_invite(mysqli $db, int $personId, string $email, string $name, int $actorId): void {
  $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
  $tokenHash = hash('sha256', $token);
  $stmt = $db->prepare('UPDATE officer_invite SET revoked_at=NOW() WHERE person_id=? AND used_at IS NULL AND revoked_at IS NULL');
  $stmt->bind_param('i', $personId); $stmt->execute(); $stmt->close();
  $stmt = $db->prepare('INSERT INTO officer_invite (person_id,email,token_hash,created_by,expires_at) VALUES (?,?,?,?,DATE_ADD(NOW(), INTERVAL 24 HOUR))');
  $stmt->bind_param('issi', $personId, $email, $tokenHash, $actorId); $stmt->execute(); $stmt->close();
  send_officer_invite($email, $name, $token);
}
