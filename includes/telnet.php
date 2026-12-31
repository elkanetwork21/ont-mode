<?php
declare(strict_types=1);

/**
 * Klien Telnet minimal berbasis socket stream.
 *
 * - Menangani negosiasi IAC (WILL/WONT/DO/DONT, subnegotiation) supaya teks
 *   yang dikirim ONT bersih dari byte kontrol.
 * - Merekam semua lalu lintas ke $transcript (tx = perintah, rx = output,
 *   sys = catatan sistem) untuk ditampilkan sebagai log job.
 * - Password yang dikirim dengan $secret=true disamarkan di transcript.
 */
final class TelnetClient
{
    /** @var resource|null */
    private $fp = null;
    private bool $closed = false;
    private string $rawTail = '';
    private string $buffer = '';
    public array $transcript = [];

    public function connect(string $host, int $port, float $timeout = 8.0): array
    {
        if ($this->fp) $this->close();
        $errno = 0;
        $errstr = '';
        $fp = @stream_socket_client("tcp://{$host}:{$port}", $errno, $errstr, max(0.5, $timeout));
        if (!$fp) {
            $msg = "Gagal terhubung ke {$host}:{$port} — {$errstr} ({$errno})";
            $this->transcript[] = ['t' => 'sys', 's' => $msg];
            return ['ok' => false, 'error' => $msg];
        }
        stream_set_blocking($fp, false);
        $this->fp     = $fp;
        $this->closed = false;
        $this->rawTail = '';
        $this->buffer  = '';
        $this->transcript[] = ['t' => 'sys', 's' => "Terhubung ke {$host}:{$port}"];
        return ['ok' => true, 'error' => ''];
    }

    public function isOpen(): bool
    {
        return is_resource($this->fp);
    }

    public function close(): void
    {
        if (is_resource($this->fp)) {
            @fclose($this->fp);
            $this->transcript[] = ['t' => 'sys', 's' => 'Koneksi ditutup'];
        }
        $this->fp = null;
    }

    public function send(string $line, bool $secret = false): void
    {
        if (!$this->isOpen()) return;
        $this->transcript[] = ['t' => 'tx', 's' => $secret ? '••••••' : $line];
        @fwrite($this->fp, $line . "\r\n");
    }

    /**
     * Tunggu sampai output cocok dengan pola regex (tanpa delimiter).
     * Pola kosong = kumpulkan output sampai timeout lalu dianggap selesai.
     *
     * @return array{ok:bool,match:string,text:string,closed:bool}
     */
    public function expect(string $pattern, float $timeout = 8.0): array
    {
        $regex    = rx($pattern);
        $deadline = microtime(true) + max(0.1, $timeout);
        $text     = $this->buffer;
        $this->buffer = '';

        while (true) {
            if ($regex !== null && preg_match($regex, $text, $m)) {
                $this->transcript[] = ['t' => 'rx', 's' => $text];
                return ['ok' => true, 'match' => $m[0], 'text' => $text, 'closed' => false];
            }
            if ($this->closed || !$this->isOpen()) break;

            $remain = $deadline - microtime(true);
            if ($remain <= 0) break;

            $this->drain(min(0.4, $remain));
            if ($this->buffer !== '') {
                $text .= $this->buffer;
                $this->buffer = '';
            }
        }

        if ($text !== '') $this->transcript[] = ['t' => 'rx', 's' => $text];
        return ['ok' => ($regex === null), 'match' => '', 'text' => $text, 'closed' => $this->closed];
    }

    private function drain(float $wait): void
    {
        if (!$this->isOpen()) return;
        $read = [$this->fp];
        $w = null;
        $e = null;
        $sec  = (int)floor($wait);
        $usec = (int)(($wait - $sec) * 1000000);
        $n = @stream_select($read, $w, $e, $sec, $usec);
        if (!$n) return;

        $data = @fread($this->fp, 8192);
        if ($data === '' || $data === false) {
            if (@feof($this->fp)) $this->closed = true;
            return;
        }
        $this->buffer .= $this->filter($data);
    }

    /** Buang byte negosiasi Telnet (IAC) dari data mentah. */
    private function filter(string $data): string
    {
        $data = $this->rawTail . $data;
        $this->rawTail = '';
        $out = '';
        $n = strlen($data);
        $i = 0;

        while ($i < $n) {
            $c = ord($data[$i]);
            if ($c !== 255) {
                $out .= $data[$i];
                $i++;
                continue;
            }
            if ($i + 1 >= $n) {
                $this->rawTail = substr($data, $i);
                break;
            }
            $cmd = ord($data[$i + 1]);

            if ($cmd === 255) {              // IAC IAC = karakter 0xFF literal
                $out .= chr(255);
                $i += 2;
                continue;
            }
            if ($cmd >= 251 && $cmd <= 254) { // WILL / WONT / DO / DONT + opsi
                if ($i + 2 >= $n) {
                    $this->rawTail = substr($data, $i);
                    break;
                }
                $opt = ord($data[$i + 2]);
                $i += 3;
                $this->respond($cmd, $opt);
                continue;
            }
            if ($cmd === 250) {              // SB ... IAC SE
                $end = strpos($data, chr(255) . chr(240), $i + 2);
                if ($end === false) {
                    $this->rawTail = substr($data, $i);
                    break;
                }
                $i = $end + 2;
                continue;
            }
            $i += 2; // NOP / GA / perintah 2-byte lain
        }

        return $out;
    }

    private function respond(int $cmd, int $opt): void
    {
        if (!$this->isOpen()) return;
        if ($cmd === 251) {                  // WILL -> DONT
            @fwrite($this->fp, chr(255) . chr(254) . chr($opt));
        } elseif ($cmd === 253) {            // DO -> WONT (kecuali SGA -> WILL)
            @fwrite($this->fp, chr(255) . chr($opt === 3 ? 251 : 252) . chr($opt));
        }
    }
}
