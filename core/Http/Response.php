<?php
declare(strict_types=1);

namespace Sp\Core\Http;

/** HTTP yanıtı. Denetleyiciler Response döndürür; App gönderir. */
final class Response
{
    /** Gövde yerine gönderilecek dosya (büyük dosyalar belleğe alınmadan akıtılır) */
    public string $file = '';

    /** @param array<string, string> $headers */
    public function __construct(
        public string $body = '',
        public int $status = 200,
        public array $headers = ['Content-Type' => 'text/html; charset=utf-8'],
    ) {
    }

    public static function html(string $html, int $status = 200): self
    {
        return new self($html, $status);
    }

    public static function json(mixed $data, int $status = 200): self
    {
        return new self((string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION), $status,
            ['Content-Type' => 'application/json; charset=utf-8']);
    }

    public static function redirect(string $to, int $status = 302): self
    {
        return new self('', $status, ['Location' => $to]);
    }

    public static function text(string $text, int $status = 200, string $type = 'text/plain'): self
    {
        return new self($text, $status, ['Content-Type' => $type . '; charset=utf-8']);
    }

    /** Dosyayı akıtarak gönderir. $download boş değilse indirme adı olur. */
    public static function file(string $path, string $type, string $download = ''): self
    {
        $r = new self('', 200, ['Content-Type' => $type, 'Content-Length' => (string) (int) @filesize($path)]);
        if ($download !== '') {
            $r->headers['Content-Disposition'] = 'attachment; filename="' . preg_replace('/[^A-Za-z0-9._-]/', '-', $download) . '"';
        }
        $r->file = $path;
        return $r;
    }

    public function withHeader(string $name, string $value): self
    {
        $this->headers[$name] = $value;
        return $this;
    }

    public function send(): void
    {
        if (!headers_sent()) {
            http_response_code($this->status);
            foreach ($this->headers as $k => $v) {
                header($k . ': ' . str_replace(["\r", "\n"], '', $v));
            }
        }
        if ($this->file !== '') {
            while (ob_get_level() > 0) {
                ob_end_clean();
            }
            readfile($this->file);
            return;
        }
        echo $this->body;
    }
}
