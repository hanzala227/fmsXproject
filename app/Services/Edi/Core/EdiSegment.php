<?php

namespace App\Services\Edi\Core;

class EdiSegment
{
    protected string $tag;
    protected array $elements = [];

    public function __construct(string $tag, array $elements = [])
    {
        $this->tag = strtoupper(trim($tag));
        $this->elements = $elements;
    }

    public static function create(string $tag, array $elements = []): self
    {
        return new self($tag, $elements);
    }

    public function getTag(): string
    {
        return $this->tag;
    }

    public function addElement($element): self
    {
        $this->elements[] = $element;
        return $this;
    }

    /**
     * Escape special UN/EDIFACT characters using the '?' release character.
     */
    public static function escape(?string $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        // Clean any newlines or non-printable chars
        $clean = preg_replace('/[\r\n\t]+/', ' ', $value);
        $clean = trim($clean);

        // Escape ?, +, :, '
        return strtr($clean, [
            '?' => '??',
            '+' => '?+',
            ':' => '?:',
            "'" => "?'",
        ]);
    }

    /**
     * Format a composite component or string.
     */
    protected function formatElement($element): string
    {
        if ($element === null || $element === '') {
            return '';
        }

        if (is_array($element)) {
            $formattedParts = array_map([self::class, 'escape'], $element);
            // Trim trailing empty components
            while (count($formattedParts) > 0 && end($formattedParts) === '') {
                array_pop($formattedParts);
            }
            return implode(':', $formattedParts);
        }

        return self::escape((string) $element);
    }

    /**
     * Render segment into official UN/EDIFACT format ending with segment terminator (').
     */
    public function render(bool $addNewline = true): string
    {
        $renderedElements = array_map([$this, 'formatElement'], $this->elements);

        // Trim trailing empty elements
        while (count($renderedElements) > 0 && end($renderedElements) === '') {
            array_pop($renderedElements);
        }

        $line = $this->tag;
        if (!empty($renderedElements)) {
            $line .= '+' . implode('+', $renderedElements);
        }
        $line .= "'";

        return $addNewline ? $line . "\n" : $line;
    }

    public function __toString(): string
    {
        return $this->render(false);
    }
}
