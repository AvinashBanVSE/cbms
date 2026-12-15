<?php

declare(strict_types=1);

namespace App\Application\Communication;

use InvalidArgumentException;

/** Development-owned content/security contract for one exact message variant. */
final readonly class MessageTemplateContract
{
    /** @var array<string,MessageTemplateField> */
    public array $fields;

    /**
     * @param  list<MessageTemplateField>  $fields
     */
    public function __construct(
        public string $identity,
        public int $version,
        public string $purpose,
        public string $channel,
        public string $language,
        public bool $protectedPurpose,
        public string $contentFormat,
        array $fields,
        public int $maximumBytes,
    ) {
        if (preg_match('/^[a-z][a-z0-9_.-]{0,149}$/D', $identity) !== 1 || $version < 1
            || preg_match('/^[a-z][a-z0-9_.-]{0,99}$/D', $purpose) !== 1
            || preg_match('/^[a-z][a-z0-9_.-]{0,49}$/D', $channel) !== 1
            || preg_match('/^[a-z]{2,3}(?:-[A-Z]{2})?$/D', $language) !== 1
            || $contentFormat !== 'plain_text'
            || $maximumBytes < 1 || $maximumBytes > 100_000 || $fields === [] || ! array_is_list($fields)) {
            throw new InvalidArgumentException('Message template contract is unavailable.');
        }
        $indexed = [];
        foreach ($fields as $field) {
            if (! $field instanceof MessageTemplateField || isset($indexed[$field->identity])) {
                throw new InvalidArgumentException('Message template field contract is unavailable.');
            }
            if ($field->sensitive && ! $protectedPurpose) {
                throw new InvalidArgumentException('Sensitive content requires a protected-purpose contract.');
            }
            $indexed[$field->identity] = $field;
        }
        $this->fields = $indexed;
    }
}
