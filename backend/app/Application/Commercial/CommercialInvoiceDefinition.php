<?php

declare(strict_types=1);

namespace App\Application\Commercial;

use DateTimeImmutable;
use InvalidArgumentException;
use JsonException;

/**
 * Accepted invoice-line snapshot. It records source references and amounts;
 * it does not determine tax, payment, settlement or revenue recognition.
 */
final readonly class CommercialInvoiceDefinition
{
    /** @var list<array{line_reference:string,source_reference:string,product_reference:string,product_version:int,price_reference:string,quantity:int,amount_minor:int}> */
    public array $lines;

    /** @param array<array-key,mixed> $lines */
    public function __construct(
        public string $contextReference,
        public string $commercialAccountReference,
        public string $currency,
        public DateTimeImmutable $dueAt,
        array $lines,
    ) {
        self::reference($contextReference, 'Commercial invoice context');
        self::reference($commercialAccountReference, 'Commercial invoice account');
        if ($currency !== 'INR' || ! array_is_list($lines) || $lines === []) {
            throw new InvalidArgumentException('Commercial invoice definition is unavailable.');
        }
        $normalized = [];
        $lineReferences = [];
        foreach ($lines as $line) {
            if (! is_array($line) || array_is_list($line)
                || array_diff(array_keys($line), ['line_reference', 'source_reference', 'product_reference',
                    'product_version', 'price_reference', 'quantity', 'amount_minor']) !== []
                || count($line) !== 7 || ! is_string($line['line_reference'] ?? null)
                || ! is_string($line['source_reference'] ?? null) || ! is_string($line['product_reference'] ?? null)
                || ! is_int($line['product_version'] ?? null) || ! is_string($line['price_reference'] ?? null)
                || ! is_int($line['quantity'] ?? null) || ! is_int($line['amount_minor'] ?? null)) {
                throw new InvalidArgumentException('Commercial invoice line is unavailable.');
            }
            foreach (['line_reference', 'source_reference', 'product_reference', 'price_reference'] as $key) {
                self::reference($line[$key], 'Commercial invoice line reference');
            }
            if ($line['product_version'] < 1 || $line['quantity'] < 1 || $line['amount_minor'] < 1) {
                throw new InvalidArgumentException('Commercial invoice line is unavailable.');
            }
            if (in_array($line['line_reference'], $lineReferences, true)) {
                throw new InvalidArgumentException('Commercial invoice line identity is duplicated.');
            }
            $lineReferences[] = $line['line_reference'];
            $normalized[] = [
                'line_reference' => $line['line_reference'], 'source_reference' => $line['source_reference'],
                'product_reference' => $line['product_reference'], 'product_version' => $line['product_version'],
                'price_reference' => $line['price_reference'], 'quantity' => $line['quantity'],
                'amount_minor' => $line['amount_minor'],
            ];
        }
        $this->lines = $normalized;
    }

    public function totalMinor(): int
    {
        $total = 0;
        foreach ($this->lines as $line) {
            if (PHP_INT_MAX - $total < $line['amount_minor']) {
                throw new InvalidArgumentException('Commercial invoice total is unavailable.');
            }
            $total += $line['amount_minor'];
        }

        return $total;
    }

    public function canonicalSnapshot(): string
    {
        try {
            return json_encode([
                'context_reference' => $this->contextReference,
                'commercial_account_reference' => $this->commercialAccountReference,
                'currency' => $this->currency, 'due_at' => $this->dueAt->format(DATE_ATOM),
                'lines' => $this->lines, 'total_minor' => $this->totalMinor(),
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Commercial invoice snapshot is unavailable.', previous: $exception);
        }
    }

    private static function reference(mixed $value, string $label): void
    {
        if (! is_string($value) || $value === '' || trim($value) !== $value || mb_strlen($value) > 150
            || preg_match('/[\r\n\x00]/', $value) === 1
            || preg_match('/^[A-Za-z0-9][A-Za-z0-9_.:-]{1,149}$/D', $value) !== 1) {
            throw new InvalidArgumentException($label.' is unavailable.');
        }
    }
}
