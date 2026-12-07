<?php

namespace App\Services;

use RuntimeException;

/**
 * Minimal ManageSieve client (RFC 5804): uploads the filters of a mailbox to Dovecot and makes them the
 * active script. It logs in as the Dovecot master user on behalf of the mailbox, like the webmail does
 * over IMAP, so no mailbox password is needed.
 */
class SieveClient
{
    /** The one script the webmail owns. Dovecot runs the active script of the user on delivery. */
    public const SCRIPT_NAME = 'webmail-filters';

    public function available(): bool
    {
        return filled(config('mail_server.dovecot_master_password'));
    }

    public function replace(string $mailbox, string $script): void
    {
        $socket = $this->connect();

        try {
            $this->readResponse($socket); // greeting with the capabilities

            $this->command($socket, 'STARTTLS');

            if (! stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                throw new RuntimeException('could not start TLS');
            }

            $this->readResponse($socket); // the capabilities again, now over TLS

            // SASL PLAIN: act as the mailbox (authzid), authenticated as the master user.
            $credentials = base64_encode("{$mailbox}\0".config('mail_server.dovecot_master_user')."\0".config('mail_server.dovecot_master_password'));
            $script = str_replace("\n", "\r\n", str_replace("\r\n", "\n", $script));
            $this->command($socket, 'AUTHENTICATE "PLAIN" "'.$credentials.'"');

            // {n+} is a non-synchronizing literal: the script follows at once.
            $this->command($socket, 'PUTSCRIPT "'.self::SCRIPT_NAME.'" {'.strlen($script)."+}\r\n".$script);
            $this->command($socket, 'SETACTIVE "'.self::SCRIPT_NAME.'"');

            fwrite($socket, "LOGOUT\r\n");
        } finally {
            fclose($socket);
        }
    }

    /** @return resource */
    private function connect()
    {
        $context = stream_context_create(['ssl' => [
            'verify_peer' => false,
            'verify_peer_name' => false,
            'allow_self_signed' => true,
        ]]);

        $socket = @stream_socket_client(
            'tcp://'.config('mail_server.sieve_host').':'.config('mail_server.sieve_port'),
            $errno, $error, 10, STREAM_CLIENT_CONNECT, $context,
        );

        if (! $socket) {
            throw new RuntimeException("cannot reach the filter service ({$error})");
        }

        stream_set_timeout($socket, 15);

        return $socket;
    }

    /** @param  resource  $socket */
    private function command($socket, string $line): string
    {
        fwrite($socket, $line."\r\n");

        return $this->readResponse($socket);
    }

    /**
     * Reads lines up to the final OK, NO or BYE. NO and BYE are errors. The server's text says what is wrong
     * (for example a syntax error in the script), either after NO or, for longer text, in a literal
     * ({n} and then n bytes) that follows it.
     *
     * @param  resource  $socket
     */
    private function readResponse($socket): string
    {
        $text = '';

        while (($line = fgets($socket)) !== false) {
            $text .= $line;

            if (! preg_match('/^(OK|NO|BYE)\b(.*)$/i', rtrim($line), $m)) {
                continue;
            }

            if (strtoupper($m[1]) === 'OK') {
                return $text;
            }

            $message = trim($m[2], " \t\"");

            if (preg_match('/\{(\d+)\+?\}$/', $message, $literal)) {
                $message = trim((string) fread($socket, (int) $literal[1]));
            }

            throw new RuntimeException(preg_replace('/\s+/', ' ', $message) ?: 'refused');
        }

        throw new RuntimeException('no answer from the filter service');
    }
}
