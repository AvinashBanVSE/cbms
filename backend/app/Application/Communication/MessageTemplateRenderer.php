<?php

declare(strict_types=1);

namespace App\Application\Communication;

use InvalidArgumentException;

/** Bounded, non-executable text rendering with exact registered-field disclosure checks. */
final readonly class MessageTemplateRenderer
{
    public function __construct(private MessageTemplateContractRegistry $contracts) {}

    /**
     * @param  array<string,mixed>  $values
     * @param  list<string>  $authorizedFields
     */
    public function render(
        string $identity,
        int $version,
        string $source,
        array $values,
        array $authorizedFields,
        MessageTemplateRenderMode $mode,
    ): RenderedMessage {
        $this->validateSource($identity, $version, $source);
        $contract = $this->contracts->require($identity, $version);
        if (preg_match_all('/\{\{([a-z][a-z0-9_.]{0,99})\}\}/D', $source, $matches) === false) {
            throw new InvalidArgumentException('Message template expression is invalid.');
        }
        $matchedPlaceholders = $matches[1];
        $placeholders = [];
        foreach ($matchedPlaceholders as $placeholder) {
            $placeholders[] = $placeholder;
        }
        $used = array_values(array_unique($placeholders));
        $authorized = array_fill_keys($authorizedFields, true);
        foreach ($used as $fieldName) {
            $field = $contract->fields[$fieldName] ?? null;
            if ($field === null || ! isset($authorized[$fieldName])) {
                throw new InvalidArgumentException('Message content disclosure is unavailable.');
            }
            if ($field->sensitive && (! $contract->protectedPurpose || $mode !== MessageTemplateRenderMode::Live)) {
                throw new InvalidArgumentException('Protected message content is unavailable for preview.');
            }
            if (! array_key_exists($fieldName, $values)) {
                if ($field->required) {
                    throw new InvalidArgumentException('Required message content is unavailable.');
                }

                continue;
            }
            if (! $field->accepts($values[$fieldName])) {
                throw new InvalidArgumentException('Message content field is invalid.');
            }
        }
        foreach ($contract->fields as $fieldName => $field) {
            if ($field->required && (! in_array($fieldName, $used, true) || ! array_key_exists($fieldName, $values))) {
                throw new InvalidArgumentException('Required message content is unavailable.');
            }
            if ($field->required && ! isset($authorized[$fieldName])) {
                throw new InvalidArgumentException('Required message disclosure is unavailable.');
            }
        }

        $content = preg_replace_callback('/\{\{([a-z][a-z0-9_.]{0,99})\}\}/D',
            static function (array $match) use ($contract, $values): string {
                $fieldName = $match[1];
                $field = $contract->fields[$fieldName] ?? null;
                if ($field === null) {
                    throw new InvalidArgumentException('Message template expression is invalid.');
                }
                if (! array_key_exists($fieldName, $values)) {
                    return '';
                }

                return $field->render($values[$fieldName]);
            }, $source);
        if (! is_string($content) || str_contains($content, '{{') || str_contains($content, '}}')) {
            throw new InvalidArgumentException('Message template expression is invalid.');
        }
        self::assertHumanContentSafe($content);
        if (strlen($content) > $contract->maximumBytes) {
            throw new InvalidArgumentException('Rendered message exceeds the registered content bound.');
        }

        return new RenderedMessage($identity, $version, $contract->channel, $contract->purpose,
            $contract->language, $contract->contentFormat, $content);
    }

    public function validateSource(string $identity, int $version, string $source): void
    {
        $contract = $this->contracts->require($identity, $version);
        RecoveryNoticePurposeContract::assertSource($identity, $source);
        if ($source === '' || strlen($source) > $contract->maximumBytes) {
            throw new InvalidArgumentException('Message template source is unavailable.');
        }
        if (preg_match_all('/\{\{([a-z][a-z0-9_.]{0,99})\}\}/', $source, $matches) === false) {
            throw new InvalidArgumentException('Message template expression is invalid.');
        }
        $withoutPlaceholders = preg_replace('/\{\{([a-z][a-z0-9_.]{0,99})\}\}/', '', $source);
        if (! is_string($withoutPlaceholders) || str_contains($withoutPlaceholders, '{{')
            || str_contains($withoutPlaceholders, '}}')) {
            throw new InvalidArgumentException('Message template expression is invalid.');
        }
        $neutralSource = preg_replace('/\{\{([a-z][a-z0-9_.]{0,99})\}\}/', 'TEMPLATEFIELD', $source);
        if (! is_string($neutralSource)) {
            throw new InvalidArgumentException('Message template expression is invalid.');
        }
        self::assertHumanContentSafe($neutralSource);
        $used = array_values(array_unique($matches[1]));
        foreach ($used as $fieldName) {
            if (! isset($contract->fields[$fieldName])) {
                throw new InvalidArgumentException('Message template expression is invalid.');
            }
        }
        foreach ($contract->fields as $fieldName => $field) {
            if ($field->required && ! in_array($fieldName, $used, true)) {
                throw new InvalidArgumentException('Required message content is unavailable.');
            }
        }
    }

    private static function assertHumanContentSafe(string $content): void
    {
        if (preg_match('//u', $content) !== 1) {
            throw new InvalidArgumentException('Human-facing message content is invalid.');
        }
        $pending = [$content];
        while ($pending !== []) {
            $next = [];
            foreach ($pending as $candidate) {
                $normalized = self::normalizeLinks($candidate);
                if (self::containsLinkOrMarkup($normalized)) {
                    throw new InvalidArgumentException('Human-facing message content violates the protected content contract.');
                }
                if (preg_match_all('/(?<![A-Za-z0-9+\/_-])[A-Za-z0-9+\/_-]{16,}={0,2}(?![A-Za-z0-9+\/_=-])/',
                    $normalized, $encodedValues) === false) {
                    throw new InvalidArgumentException('Human-facing message content is invalid.');
                }
                foreach ($encodedValues[0] as $encodedValue) {
                    $decoded = base64_decode(strtr($encodedValue, '-_', '+/'), true);
                    if (is_string($decoded) && $decoded !== $normalized && preg_match('//u', $decoded) === 1) {
                        $next[hash('sha256', $decoded)] = $decoded;
                    }
                }
            }
            $pending = array_values($next);
        }
    }

    private static function normalizeLinks(string $content): string
    {
        $normalized = $content;
        for ($iteration = 0; $iteration < 3; $iteration++) {
            $decoded = rawurldecode(html_entity_decode($normalized, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if ($decoded === $normalized) {
                break;
            }
            $normalized = $decoded;
        }
        $normalized = strtr($normalized, ["\u{200B}" => '', "\u{200C}" => '', "\u{200D}" => '',
            "\u{202A}" => '', "\u{202B}" => '', "\u{202C}" => '', "\u{202D}" => '', "\u{202E}" => '',
            "\u{2066}" => '', "\u{2067}" => '', "\u{2068}" => '', "\u{2069}" => '', "\u{FEFF}" => '',
            "\u{2024}" => '.', "\u{3002}" => '.', "\u{FF0E}" => '.', "\u{FF1A}" => ':',
            "\u{FF0F}" => '/', "\u{2215}" => '/', '\\' => '/']);

        return $normalized;
    }

    private static function containsLinkOrMarkup(string $content): bool
    {
        return preg_match('/\b(?:https?|ftp|file|javascript|vbscript|data|mailto|tel)\s*:/iu', $content) === 1
            || preg_match('/(?:^|[^\p{L}\p{N}])www\s*\./iu', $content) === 1
            || preg_match('/(?<![@\p{L}\p{N}_-])(?:[\p{L}\p{N}](?:[\p{L}\p{N}-]{0,61}[\p{L}\p{N}])?\.)+[\p{L}]{2,63}(?::[0-9]{1,5})?(?:[\/?#][^\s]*)?/iu', $content) === 1
            || preg_match('~(?:^|\s)//[^\s]+~u', $content) === 1
            || preg_match('/<\s*\/?\s*[a-z!][^>]*>/iu', $content) === 1;
    }
}
