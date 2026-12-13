<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\UnreadableFile;
use DateTimeImmutable;
use DateTimeZone;
use DOMElement;
use DOMNode;
use Exception;
use Generator;
use XMLReader;

/**
 * Reading GPX and TCX files: streamed with XMLReader (a long ride is megabytes of points), each
 * point expanded into a DOM element to read its children. Names are matched by local name, so a
 * namespace prefix or version (GPX 1.0 or 1.1) does not matter. No network access and no external
 * entities: libxml's defaults, with LIBXML_NONET.
 */
final class XmlFile
{
    private function __construct()
    {
    }

    /**
     * Every element of the document, in document order; the reader is positioned on it (its
     * `localName`, `depth`; `expanded()` gives it with its children).
     *
     * @return Generator<int, XMLReader>
     * @throws UnreadableFile when the contents are not well-formed XML
     */
    public static function elements(string $plain): Generator
    {
        if (trim($plain) === '') {
            throw new UnreadableFile('An empty file.');
        }
        $previous = libxml_use_internal_errors(true);
        libxml_clear_errors();
        try {
            $reader = XMLReader::fromString($plain, null, LIBXML_NONET);
            while ($reader->read()) {
                if ($reader->nodeType === XMLReader::ELEMENT) {
                    yield $reader;
                }
            }
            $error = libxml_get_last_error();
            if ($error !== false) {
                throw new UnreadableFile('Not well-formed XML: ' . trim($error->message));
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    /** The local name of the root element; null when the contents are not XML. */
    public static function rootOf(string $plain): ?string
    {
        try {
            foreach (self::elements($plain) as $reader) {
                return $reader->localName;
            }
        } catch (UnreadableFile) {
            return null;
        }

        return null;
    }

    /** The element the reader is on, with its children. */
    public static function expanded(XMLReader $reader): DOMElement
    {
        $node = $reader->expand();
        if (!$node instanceof DOMElement) {
            throw new UnreadableFile('Not well-formed XML around <' . $reader->localName . '>.');
        }

        return $node;
    }

    /** The first child element with this local name; null when there is none. */
    public static function child(?DOMElement $parent, string $localName): ?DOMElement
    {
        foreach ($parent->childNodes ?? [] as $node) {
            if ($node instanceof DOMElement && $node->localName === $localName) {
                return $node;
            }
        }

        return null;
    }

    /** The text of the first element with this local name anywhere below; null when there is none. */
    public static function descendantText(DOMElement $parent, string $localName): ?string
    {
        $found = $parent->getElementsByTagNameNS('*', $localName)->item(0);

        return $found instanceof DOMNode ? $found->textContent : null;
    }

    /** An ISO 8601 time (`2023-05-05T14:38:59Z`, with or without fractions), in UTC; null when not one. */
    public static function time(?string $text): ?DateTimeImmutable
    {
        $text = trim($text ?? '');
        if ($text === '') {
            return null;
        }
        try {
            return new DateTimeImmutable($text)->setTimezone(new DateTimeZone('UTC'));
        } catch (Exception) {
            return null;
        }
    }

    public static function float(?string $text): ?float
    {
        $text = trim($text ?? '');

        return is_numeric($text) ? (float) $text : null;
    }

    public static function int(?string $text): ?int
    {
        $number = self::float($text);

        return $number === null ? null : (int) round($number);
    }
}
