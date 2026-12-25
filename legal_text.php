<?php
declare(strict_types=1);

function render_legal_text(string $text): string
{
    // Convert only explicit Markdown-style links, while validating and escaping everything else.
    $pattern = '/\[([^\]\r\n]+)\]\((https?:\/\/[^\s)]+|mailto:[^\s)]+)\)/i';
    $offset = 0;
    $rendered = '';

    while (preg_match($pattern, $text, $matches, PREG_OFFSET_CAPTURE, $offset) === 1) {
        $match = $matches[0][0];
        $matchOffset = $matches[0][1];
        $label = $matches[1][0];
        $url = $matches[2][0];

        $rendered .= h(substr($text, $offset, $matchOffset - $offset));
        $parsedUrl = parse_url($url);
        $scheme = is_array($parsedUrl) ? strtolower((string) ($parsedUrl['scheme'] ?? '')) : '';
        $safeUrl = match ($scheme) {
            'http', 'https' => filter_var($url, FILTER_VALIDATE_URL) !== false
                && isset($parsedUrl['host']),
            'mailto' => filter_var(substr($url, strlen('mailto:')), FILTER_VALIDATE_EMAIL) !== false,
            default => false,
        };

        if ($safeUrl) {
            $rendered .= '<a href="' . h($url) . '">' . h($label) . '</a>';
        } else {
            $rendered .= h($match);
        }

        $offset = $matchOffset + strlen($match);
    }

    $rendered .= h(substr($text, $offset));

    return $rendered;
}
