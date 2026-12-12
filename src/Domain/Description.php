<?php

declare(strict_types=1);

namespace App\Domain;

use RuntimeException;

/** An activity's description: free text, possibly empty, at most 10,000 characters. */
final readonly class Description
{
    public const int MAX_LENGTH = 10_000;

    private function __construct(private string $text)
    {
    }

    public static function from(string $text): self|InvalidValue
    {
        $text = trim($text);

        return mb_strlen($text) > self::MAX_LENGTH
            ? new InvalidValue(
                'description',
                'TOO_LONG',
                sprintf('The description is longer than %d characters.', self::MAX_LENGTH),
            )
            : new self($text);
    }

    public static function empty(): self
    {
        return new self('');
    }

    public static function fromTrusted(string $text): self
    {
        $parsed = self::from($text);
        if ($parsed instanceof InvalidValue) {
            throw new RuntimeException('A stored or synced description is not valid: ' . $parsed->message);
        }

        return $parsed;
    }

    public function asString(): string
    {
        return $this->text;
    }

    public function equals(self $other): bool
    {
        return $this->text === $other->text;
    }
}
