<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Observability\Formatter;

/**
 * Takes tokens, passwords, e-mail addresses, phone numbers and full IP addresses out of a text.
 *
 * It is the last net below the rules of scripts/check-logging.php: the messages of the framework
 * and of the libraries can hold what a client sent.
 */
final readonly class LogRedactor
{
    private const PATTERNS = [
        // The referrer that Symfony adds to a missing route.
        '/ \(from "[^"]*"\)/' => '',
        '/\?[^\s"]+/' => '?REDACTED',
        '/\b(Bearer|Basic)\s+[^\s"\',]+/i' => '$1 REDACTED',
        '/\beyJ[\w-]+\.[\w-]+(?:\.[\w-]*)?/' => 'REDACTED',
        '/\bDigest\s+\w+=[^\r\n]*/i' => 'Digest REDACTED',
        '/\bCookie:[^\r\n]*/i' => 'Cookie: REDACTED',
        self::SECRET => '$1REDACTED',
        self::EMAIL => 'REDACTED',
        '/\+\d[\d ()-]{6,}\d/' => 'REDACTED',
        // A phone number without "+", also as a part of a path. No time, version or decimal.
        '/(?<![\w.:-])\d{9,15}(?!\w)/' => 'REDACTED',
        '/(?<![\d.])(\d{1,3}\.\d{1,3})\.\d{1,3}\.\d{1,3}(?!\.?\d)/' => '$1.x.x',
        self::FULL_IPV6 => '$1:x',
        self::SHORT_IPV6 => '$1:x',
    ];
    private const SECRET = <<<'REGEX'
        /((?:password|passwd|secret|token|credentials?|(?:api|secret|access|private)[_-]?key)
        ["']?\s*[=:]\s*)
        (?:"(?:[^"\\]++|\\.)*+"|'(?:[^'\\]++|\\.)*+'|[^\s"',;&]+)/xi
        REGEX;
    /** With "@", or "%40" as in a URL. */
    private const EMAIL = <<<'REGEX'
        /(?<![^\s"'<>:(=])[^\s"'<>:@(=%]*+(?:%(?!40)[^\s"'<>:@(=%]*+)*+(?:@|%40)[^\s"'<>)]+/x
        REGEX;
    private const FULL_IPV6 = <<<'REGEX'
        /(?<![\w:])([0-9a-f]{1,4}:[0-9a-f]{1,4})(?::[0-9a-f]{1,4}){6}(?!\w|:[\w:])/i
        REGEX;
    /** An address that is shortened with "::". */
    private const SHORT_IPV6 = <<<'REGEX'
        /(?<![\w:])([0-9a-f]{1,4}(?::[0-9a-f]{1,4})?)(?::[0-9a-f]{1,4}){0,5}
        ::(?:[0-9a-f]{1,4}(?::[0-9a-f]{1,4}){0,5})?(?!\w|:[\w:])/xi
        REGEX;
    private const SENSITIVE_KEY = <<<'REGEX'
        /(?:password(?:_?hash)?|passwd|secret|token|jwt|credentials?|authorization|cookies?|headers?
        |(?:api|secret|access|private)_?key|e?mail(?:_?address)?|phone(?:_?number)?|initials
        |username|body|content|payload|(?:first|last|full|^)_?name)$/xi
        REGEX;

    public function redact(string $text, int $length): string
    {
        // A pattern that fails gives null: then nothing of the text is written.
        $clean = preg_replace(array_keys(self::PATTERNS), self::PATTERNS, $text) ?? '';

        return mb_substr($clean, 0, $length);
    }

    public function isSensitive(string $key): bool
    {
        return preg_match(self::SENSITIVE_KEY, $key) === 1;
    }
}
