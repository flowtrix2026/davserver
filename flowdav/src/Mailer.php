<?php
declare(strict_types=1);

namespace FlowDAV;

/**
 * Kleiner SMTP-Versand mit geprueftem TLS. Konfiguration je Mandant ('mail').
 * Unverschluesselt nur zu 127.0.0.1 (Tests, lokaler Mailserver auf demselben Rechner).
 */
final class Mailer
{
    private $socket;

    public function __construct(private readonly array $config)
    {
    }

    public static function address(string $value): ?string
    {
        $value = trim($value);

        return strlen($value) <= 254 && !preg_match('/[\x00-\x20<>",;]/', $value) && filter_var($value, FILTER_VALIDATE_EMAIL) ? $value : null;
    }

    /**
     * @param ?string $ics Kalendereinladung (METHOD:REQUEST)
     * @param ?array{0: string, 1: string} $file Anhang als [Dateiname, Inhalt]
     */
    public function send(string $to, string $subject, string $text, ?string $replyTo = null, ?string $ics = null, ?array $file = null): void
    {
        $from = self::address((string) ($this->config['from'] ?? ''));
        $to = self::address($to);
        if ($from === null || $to === null) {
            throw new \RuntimeException('Ungueltige E-Mail-Adresse');
        }
        $encode = static fn (string $v) => mb_encode_mimeheader(trim(preg_replace('/[\x00-\x1F\x7F]+/', ' ', $v)), 'UTF-8', 'B', "\r\n");
        $headers = [
            'Date: ' . date(DATE_RFC2822),
            'From: <' . $from . '>',
            'To: <' . $to . '>',
            'Subject: ' . $encode($subject),
            'Message-ID: <' . bin2hex(random_bytes(16)) . '@' . substr($from, strrpos($from, '@') + 1) . '>',
            'MIME-Version: 1.0',
            'Auto-Submitted: auto-generated',
        ];
        if ($replyTo !== null && ($replyTo = self::address($replyTo)) !== null) {
            $headers[] = 'Reply-To: <' . $replyTo . '>';
        }
        $part = static fn (string $type, string $body) => "Content-Type: $type; charset=utf-8" . ($type === 'text/calendar' ? '; method=' . (preg_match('/^METHOD:(CANCEL|REPLY)\r?$/m', $body, $m) ? $m[1] : 'REQUEST') : '')
            . "\r\nContent-Transfer-Encoding: base64\r\n\r\n" . rtrim(chunk_split(base64_encode($body)));
        if ($file !== null) {
            $boundary = 'fd-' . bin2hex(random_bytes(12));
            $name = preg_replace('/[^A-Za-z0-9._-]+/', '_', $file[0]);
            $headers[] = "Content-Type: multipart/mixed; boundary=\"$boundary\"";
            $message = implode("\r\n", $headers) . "\r\n\r\n--$boundary\r\n" . $part('text/plain', $text)
                . "\r\n--$boundary\r\nContent-Type: application/octet-stream; name=\"$name\"\r\nContent-Disposition: attachment; filename=\"$name\""
                . "\r\nContent-Transfer-Encoding: base64\r\n\r\n" . rtrim(chunk_split(base64_encode($file[1]))) . "\r\n--$boundary--";
        } elseif ($ics === null) {
            $message = implode("\r\n", $headers) . "\r\n" . $part('text/plain', $text);
        } else {
            $boundary = 'fd-' . bin2hex(random_bytes(12));
            $headers[] = "Content-Type: multipart/alternative; boundary=\"$boundary\"";
            $message = implode("\r\n", $headers) . "\r\n\r\n--$boundary\r\n" . $part('text/plain', $text)
                . "\r\n--$boundary\r\n" . $part('text/calendar', $ics) . "\r\n--$boundary--";
        }
        $this->deliver($from, $to, $message);
    }

    private function deliver(string $from, string $to, string $message): void
    {
        $host = (string) ($this->config['host'] ?? '');
        $security = (string) ($this->config['security'] ?? 'tls');
        if ($security === 'none' && $host !== '127.0.0.1') {
            throw new \RuntimeException('Unverschluesselter Versand nur an 127.0.0.1');
        }
        if (!in_array($security, ['tls', 'starttls', 'none'], true)) {
            throw new \RuntimeException('Unbekannte Verschluesselung');
        }
        $context = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $host]
            + (isset($this->config['cafile']) ? ['cafile' => $this->config['cafile']] : [])]);
        $port = (int) ($this->config['port'] ?? ($security === 'tls' ? 465 : 587));
        $this->socket = @stream_socket_client(($security === 'tls' ? 'tls' : 'tcp') . "://$host:$port", $errno, $error, 10, STREAM_CLIENT_CONNECT, $context);
        if (!$this->socket) {
            throw new \RuntimeException('Mailserver nicht erreichbar');
        }
        stream_set_timeout($this->socket, 15);
        try {
            $this->expect(220);
            $name = substr($from, strrpos($from, '@') + 1);
            $this->command("EHLO $name", 250);
            if ($security === 'starttls') {
                $this->command('STARTTLS', 220);
                if (!@stream_socket_enable_crypto($this->socket, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) {
                    throw new \RuntimeException('TLS-Aufbau fehlgeschlagen');
                }
                $this->command("EHLO $name", 250);
            }
            if (($this->config['user'] ?? '') !== '') {
                $this->command('AUTH PLAIN ' . base64_encode("\0" . $this->config['user'] . "\0" . ($this->config['password'] ?? '')), 235);
            }
            $this->command("MAIL FROM:<$from>", 250);
            $this->command("RCPT TO:<$to>", 250);
            $this->command('DATA', 354);
            $this->command(preg_replace('/^\./m', '..', $message) . "\r\n.", 250);
            fwrite($this->socket, "QUIT\r\n");
        } finally {
            fclose($this->socket);
        }
    }

    private function command(string $line, int $expected): void
    {
        // Grosse Nachrichten (Anhang) gehen nicht in einem Stueck auf die Leitung.
        for ($data = $line . "\r\n"; $data !== ''; $data = substr($data, $written)) {
            $written = @fwrite($this->socket, substr($data, 0, 65536));
            if (!$written) {
                throw new \RuntimeException('Verbindung zum Mailserver abgebrochen');
            }
        }
        $this->expect($expected);
    }

    private function expect(int $code): void
    {
        do {
            $line = fgets($this->socket, 1024);
        } while ($line !== false && ($line[3] ?? '') === '-');
        if ($line === false || (int) substr($line, 0, 3) !== $code) {
            // Die Antwort kann Adressen enthalten; nur den Code melden.
            throw new \RuntimeException('Mailserver antwortet ' . (int) substr((string) $line, 0, 3));
        }
    }
}
